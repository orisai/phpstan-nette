<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPStan\Collectors\Collector;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_filter;
use function array_merge;
use function array_values;
use function count;
use function dirname;
use function in_array;
use function sprintf;
use function strlen;
use function substr;

/**
 * The data of every collector is encoded where it leaves a worker and decoded where it is read, or it loses the bytes
 * of the names that are not valid UTF-8.
 */
final class CollectedDataTest extends BaseTestCase
{

	public function testEveryCollectorReturnsEncodedData(): void
	{
		$collectors = 0;
		$plain = [];
		foreach (self::files() as $file => $nodes) {
			foreach ((new NodeFinder())->findInstanceOf($nodes, Class_::class) as $class) {
				$implemented = [];
				foreach ($class->implements as $name) {
					$implemented[] = $name->toString();
				}

				if (!in_array(Collector::class, $implemented, true)) {
					continue;
				}

				$collectors++;
				$method = $class->getMethod('processNode');
				self::assertNotNull($method, $file);
				foreach ((new NodeFinder())->findInstanceOf($method->stmts ?? [], Return_::class) as $return) {
					if ($return->expr === null || !self::isEncoded($return->expr)) {
						$plain[] = sprintf('%s:%d', $file, $return->getStartLine());
					}
				}
			}
		}

		self::assertGreaterThan(20, $collectors);
		self::assertSame([], $plain, 'Return the data through SentText::encode().');
	}

	public function testEveryEmittedDataAreEncoded(): void
	{
		$emitted = 0;
		$plain = [];
		foreach (self::files() as $file => $nodes) {
			foreach (self::calls($nodes, 'emitCollectedData') as $call) {
				$emitted++;
				if (!self::isEncoded($call->getArgs()[1]->value)) {
					$plain[] = sprintf('%s:%d', $file, $call->getStartLine());
				}
			}
		}

		self::assertGreaterThan(5, $emitted);
		self::assertSame([], $plain, 'Emit the data through SentText::encode().');
	}

	public function testEveryReadDataAreDecoded(): void
	{
		$reads = 0;
		$plain = [];
		foreach (self::files() as $file => $nodes) {
			$decoded = [];
			foreach ((new NodeFinder())->findInstanceOf($nodes, StaticCall::class) as $call) {
				if (self::isOfSentText($call, 'decode')) {
					$decoded = array_merge($decoded, self::reads($call->getArgs()));
				}
			}

			foreach ((new NodeFinder())->findInstanceOf($nodes, Foreach_::class) as $loop) {
				if (self::isDecodedInLoop($loop)) {
					$decoded = array_merge($decoded, self::reads([$loop->expr]));
				}
			}

			foreach (self::reads($nodes) as $read) {
				$reads++;
				if (!in_array($read, $decoded, true)) {
					$plain[] = sprintf('%s:%d', $file, $read->getStartLine());
				}
			}
		}

		self::assertGreaterThan(20, $reads);
		self::assertSame([], $plain, 'Read the data through SentText::decode().');
	}

	/**
	 * Whether the value is encoded data or none.
	 */
	private static function isEncoded(Expr $value): bool
	{
		if ($value instanceof Ternary) {
			return $value->if !== null && self::isEncoded($value->if) && self::isEncoded($value->else);
		}

		return ($value instanceof Expr\ConstFetch && $value->name->toLowerString() === 'null')
			|| ($value instanceof Expr\Array_ && $value->items === [])
			|| ($value instanceof StaticCall && self::isOfSentText($value, 'encode'));
	}

	/**
	 * Whether the loop decodes the data of each file, or reads none (`$_`).
	 */
	private static function isDecodedInLoop(Foreach_ $loop): bool
	{
		if (!$loop->valueVar instanceof Variable) {
			return false;
		}

		$name = $loop->valueVar->name;
		foreach ((new NodeFinder())->findInstanceOf($loop->stmts, StaticCall::class) as $call) {
			$data = self::isOfSentText($call, 'decode') ? $call->getArgs()[0]->value : null;
			if ($data instanceof Variable && $data->name === $name) {
				return true;
			}
		}

		return $name === '_';
	}

	private static function isOfSentText(StaticCall $call, string $method): bool
	{
		return $call->class instanceof Name
			&& $call->class->toString() === SentText::class
			&& $call->name instanceof Identifier
			&& $call->name->toString() === $method;
	}

	/**
	 * The calls of `CollectedDataNode::get()` and `iterate()`: with the class of a collector.
	 *
	 * @param array<Node> $nodes
	 * @return list<MethodCall>
	 */
	private static function reads(array $nodes): array
	{
		return array_values(array_filter(
			array_merge(self::calls($nodes, 'get'), self::calls($nodes, 'iterate')),
			static function (MethodCall $call): bool {
				$type = count($call->getArgs()) === 1 ? $call->getArgs()[0]->value : null;

				return ($type instanceof Expr\ClassConstFetch
						&& $type->class instanceof Name
						&& substr($type->class->toString(), -strlen('Collector')) === 'Collector')
					|| ($type instanceof MethodCall
						&& $type->name instanceof Identifier
						&& $type->name->toString() === 'collectorType');
			},
		));
	}

	/**
	 * @param array<Node> $nodes
	 * @return list<MethodCall>
	 */
	private static function calls(array $nodes, string $method): array
	{
		return array_values(array_filter(
			(new NodeFinder())->findInstanceOf($nodes, MethodCall::class),
			static fn (MethodCall $call): bool => $call->name instanceof Identifier && $call->name->toString() === $method,
		));
	}

	/**
	 * @return array<string, array<Node>> the statements of every file of the library, by its path
	 */
	private static function files(): array
	{
		static $files = null;
		if ($files !== null) {
			return $files;
		}

		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$root = dirname(__DIR__, 2);
		$files = [];
		foreach (Finder::findFiles('*.php')->from($root . '/src') as $file) {
			$traverser = new NodeTraverser();
			$traverser->addVisitor(new NameResolver());
			$files[substr((string) $file, strlen($root) + 1)] = $traverser->traverse(
				$parser->parse(FileSystem::read((string) $file)) ?? [],
			);
		}

		return $files;
	}

}
