<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects;

use OriPhpstan\Nette\Forms\Inference\EventContextLocator;
use OriPhpstan\Nette\Forms\Rule\Effects\Bodies;
use OriPhpstan\Nette\Forms\Rule\Effects\Selection;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy\LegacyEventContextLocator;
use Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy\LegacyReadPoint;
use Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy\LegacyVisibleAdds;
use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function file_get_contents;
use function getenv;
use function is_array;
use function is_string;
use function json_encode;
use function realpath;
use function sort;
use function spl_object_id;
use function usort;

// The read point's answers over the tracing core's facts against the syntax walks they replaced, file by file.
final class ReadPointComparison
{

	public int $files = 0;

	public int $unparsed = 0;

	public int $bodies = 0;

	public int $reads = 0;

	public int $decisions = 0;

	/** @var list<string> */
	public array $differences = [];

	/** @var list<string> */
	public array $corrections = [];

	/**
	 * @return list<string>
	 */
	public static function corpus(): array
	{
		$root = dirname(__DIR__, 5);
		$vendor = getenv('COMPOSER_VENDOR_DIR');
		$files = [];
		foreach (['tests', 'src', is_string($vendor) && $vendor !== '' ? $vendor : 'vendor'] as $directory) {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS),
			);
			foreach ($iterator as $file) {
				if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
					$files[] = (string) realpath($file->getPathname());
				}
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * @param list<string> $files
	 */
	public function compareFiles(array $files): void
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		foreach ($files as $file) {
			try {
				$ast = $parser->parse((string) file_get_contents($file)) ?? [];
			} catch (Error $e) {
				$this->unparsed++;

				continue;
			}

			$this->files++;
			$this->compare($file, $ast);
		}
	}

	/**
	 * @param array<Stmt> $ast
	 */
	public function compare(string $file, array $ast): void
	{
		$finder = new NodeFinder();
		$lists = [$ast];
		foreach ($finder->findInstanceOf($ast, Namespace_::class) as $namespace) {
			$lists[] = $namespace->stmts;
		}

		foreach ($lists as $list) {
			$facts = Bodies::ofStatements($list);
			if ($facts !== null) {
				$this->compareBody($file, $list, $facts, false);
			}
		}

		foreach ($finder->find($ast, static fn (Node $node): bool => $node instanceof ClassMethod
			|| $node instanceof Function_
			|| $node instanceof Closure) as $function) {
			if ($function instanceof FunctionLike && $function->getStmts() !== null) {
				$this->compareBody(
					$file,
					$function->getStmts(),
					Bodies::ofFunction($function), // @phpstan-ignore argument.type
					!$function instanceof Closure,
				);
			}
		}

		$point = new ReflectionMethod(ReadPoint::class, 'point');
		$point->setAccessible(true);
		$reads = $finder->find($ast, static fn (Node $node): bool => $node instanceof ArrayDimFetch
			|| $node instanceof MethodCall
			|| $node instanceof PropertyFetch);
		foreach ($reads as $read) {
			if (!$read instanceof ArrayDimFetch && !$read instanceof MethodCall && !$read instanceof PropertyFetch) {
				continue;
			}

			$this->reads++;
			$at = $file . ':' . $read->getStartLine() . ':' . $read->getStartFilePos();
			$this->same(
				$at . ' point',
				self::legacyPoint(LegacyReadPoint::point($ast, $read)),
				self::newPoint($point->invoke(null, $ast, $read)),
			);

			$name = self::nameOf($read);
			if ($name !== null) {
				$this->corrected(
					$at . ' addedBefore',
					LegacyReadPoint::addedBefore($ast, $read, $read->var, $name),
					ReadPoint::addedBefore($ast, $read, $read->var, $name),
				);
				$legacyClosure = LegacyVisibleAdds::innermostClosure($ast, $read->getStartFilePos());
				$facts = Bodies::ofStatements($ast);
				$newClosure = $facts === null
					? null
					: Selection::innermostClosureAsVisibleAdds(
						$facts,
						$read->getStartFilePos(),
					);
				$this->same($at . ' innermostClosure', self::id($legacyClosure), self::id($newClosure));
				if ($legacyClosure !== null && $legacyClosure === $newClosure) {
					$this->corrected(
						$at . ' addedBefore in closure',
						LegacyReadPoint::addedBefore($legacyClosure->stmts, $read, $read->var, $name),
						ReadPoint::addedBefore($newClosure->stmts, $read, $read->var, $name),
					);
				}
			}

			$matches = static fn (Expr $expr): bool => $expr instanceof ArrayDimFetch
				&& $read instanceof ArrayDimFetch
				&& $expr->dim instanceof String_
				&& $read->dim instanceof String_
				&& $expr->dim->value === $read->dim->value;
			$this->same(
				$at . ' readBefore',
				LegacyReadPoint::readBefore($ast, $read, $matches),
				ReadPoint::readBefore($ast, $read, $matches),
			);

			$root = $read->var;
			while ($root instanceof ArrayDimFetch || $root instanceof MethodCall || $root instanceof PropertyFetch) {
				$root = $root->var;
			}

			if ($root instanceof Variable) {
				$this->corrected(
					$at . ' aliasOf',
					self::id(LegacyReadPoint::aliasOf($ast, $read, $root)),
					self::id(ReadPoint::aliasOf($ast, $read, $root)),
				);
			}

			$legacy = LegacyEventContextLocator::enclosingEventRegistration($ast, $read);
			$new = EventContextLocator::enclosingEventRegistration($ast, $read);
			$this->same(
				$at . ' events',
				[
					LegacyEventContextLocator::enclosingEventName($ast, $read),
					$legacy === null ? null : [$legacy[0], spl_object_id($legacy[1])],
					self::id(LegacyEventContextLocator::innermostClosure($ast, $read)),
					LegacyEventContextLocator::isInClosure($ast, $read),
					LegacyEventContextLocator::isInRuleCallback($ast, $read),
				],
				[
					EventContextLocator::enclosingEventName($ast, $read),
					$new === null ? null : [$new[0], spl_object_id($new[1])],
					self::id(EventContextLocator::innermostClosure($ast, $read)),
					EventContextLocator::isInClosure($ast, $read),
					EventContextLocator::isInRuleCallback($ast, $read),
				],
			);
		}
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function compareBody(string $file, array $stmts, VariableEffects $facts, bool $returns): void
	{
		$this->bodies++;
		$at = $file . ':' . ($stmts === [] ? 0 : $stmts[array_keys($stmts)[0]]->getStartLine()) . ' body';
		$legacy = LegacyReadPoint::subtree($stmts);
		$newWrites = Selection::writesAsReadPoint($facts);
		$names = [];
		foreach ([$legacy[0], $newWrites] as $writes) {
			foreach ($writes as $name => $_) {
				$names[$name] = true;
			}
		}

		foreach ($names as $name => $_) {
			$this->same(
				$at . ' writes of $' . $name,
				array_map([self::class, 'id'], $legacy[0][$name] ?? []),
				array_map([self::class, 'id'], $newWrites[$name] ?? []),
			);
		}

		$this->same($at . ' changes', self::sorted($legacy[2]), self::sorted(Selection::changesAsReadPoint($facts)));
		$this->same($at . ' removes', $legacy[1], Selection::removesAsReadPoint($facts));
		if ($returns) {
			$this->same($at . ' returns', $legacy[3], Selection::returnsAsReadPoint($facts, array_values($stmts)));
		}
	}

	// An answer the read point's corrections may change (design rulings, 2026-11-30): counted, not a difference.

	/**
	 * @param mixed $legacy
	 * @param mixed $new
	 */
	private function corrected(string $what, $legacy, $new): void
	{
		$this->decisions++;
		if ($legacy !== $new) {
			$this->corrections[] = $what . ': ' . json_encode($legacy) . ' vs ' . json_encode($new);
		}
	}

	/**
	 * @param mixed $legacy
	 * @param mixed $new
	 */
	private function same(string $what, $legacy, $new): void
	{
		$this->decisions++;
		if ($legacy !== $new) {
			$this->differences[] = $what . ': ' . json_encode($legacy) . ' vs ' . json_encode($new);
		}
	}

	private static function nameOf(Expr $read): ?string
	{
		if ($read instanceof ArrayDimFetch) {
			return $read->dim instanceof String_ ? $read->dim->value : null;
		}

		if ($read instanceof MethodCall && !$read->isFirstClassCallable()) {
			$first = $read->getArgs()[0] ?? null;

			return $first !== null && $first->value instanceof String_ ? $first->value->value : null;
		}

		return null;
	}

	private static function id(?Node $node): ?int
	{
		return $node === null ? null : spl_object_id($node);
	}

	/**
	 * @param list<array{int, int, string|null}> $changes
	 * @return list<array{int, int, string|null}>
	 */
	private static function sorted(array $changes): array
	{
		usort($changes, static fn (array $a, array $b): int => $a <=> $b);

		return $changes;
	}

	/**
	 * @param array<mixed>|null $point
	 * @return array<mixed>|null
	 */
	private static function legacyPoint(?array $point): ?array
	{
		if ($point === null) {
			return null;
		}

		[$chain, $scope, $closures, $handedTo, $class] = $point;

		return [
			self::chain($chain),
			self::list($scope),
			array_map([self::class, 'id'], $closures),
			array_map(static fn (array $pair): array => [spl_object_id($pair[0]), spl_object_id($pair[1])], $handedTo),
			self::id($class),
		];
	}

	/**
	 * @param mixed $point
	 * @return array<mixed>|null
	 */
	private static function newPoint($point): ?array
	{
		if (!is_array($point)) {
			return null;
		}

		[$chain, $scope, $closures, $handedTo, $class] = $point;
		$node = $scope instanceof VariableEffects ? $scope->getNode() : null;

		return [
			self::chain($chain),
			$node instanceof FunctionLike ? self::list($node->getStmts() ?? []) : null,
			array_map([self::class, 'id'], $closures),
			array_map(static fn (array $pair): array => [spl_object_id($pair[0]), spl_object_id($pair[1])], $handedTo),
			self::id($class),
		];
	}

	/**
	 * @param list<array{array<Stmt>, int}> $chain
	 * @return list<array{array<int|null>, int}>
	 */
	private static function chain(array $chain): array
	{
		return array_map(static fn (array $link): array => [self::list($link[0]), $link[1]], $chain);
	}

	/**
	 * @param array<Stmt> $list
	 * @return list<int>
	 */
	private static function list(array $list): array
	{
		return array_map(static fn (Node $node): int => spl_object_id($node), array_values($list));
	}

}
