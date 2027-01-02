<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Ir\CallableCreation;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_reverse;
use function file_get_contents;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function lcfirst;
use function preg_match;
use function sha1;
use function sort;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

/**
 * Every `$x->on<Event>[] = <callable>` (or `= [...]`, `array_push()`) a first-party method writes on an object other
 * than `$this`, as plain facts per file, kept under the file's content hash.
 */
final class EventAppendIndex
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-event-appends-';

	private const MAX_DEPTH = 3;

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private Cache $cache;

	private string $identity;

	/** @var array<string, list<EventAppend>> */
	private array $files = [];

	/** @var array<string, list<EventAppend>>|null */
	private ?array $byEvent = null;

	private int $extracted = 0;

	private FileReplacement $replacement;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(
		array $paths,
		FileFinder $fileFinder,
		Parser $parser,
		Cache $cache,
		?PhpVersion $phpVersion = null,
		?string $codeVersion = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->paths = $paths;
		$this->fileFinder = $fileFinder;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->identity = self::FORMAT_VERSION . '|' . ($codeVersion ?? ComponentTracingCodeVersion::get()) . '|'
			. ($phpVersion === null ? '' : $phpVersion->getVersionId());
	}

	/**
	 * How many files' facts this process extracted rather than read from the store.
	 */
	public function getExtracted(): int
	{
		return $this->extracted;
	}

	/**
	 * The facts of a file computed while its parse is at hand, kept for the workers and later runs.
	 */
	public function prime(string $file): void
	{
		$this->factsOf($file);
	}

	/**
	 * @return list<EventAppend>
	 */
	public function appendsOf(string $event): array
	{
		if ($this->byEvent === null) {
			$this->byEvent = [];
			$files = $this->replacement->analysedFiles($this->fileFinder->findFiles($this->paths)->getFiles());
			sort($files);
			foreach ($files as $file) {
				foreach ($this->factsOf($file) as $append) {
					$this->byEvent[$append->getEvent()][] = $append;
				}
			}
		}

		return $this->byEvent[$event] ?? [];
	}

	/**
	 * @return list<EventAppend>
	 */
	public function factsOf(string $file): array
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$code = @file_get_contents($file);
		if (!is_string($code) || strpos($code, '->on') === false) {
			return $this->files[$file] = [];
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity . '|' . sha1($code);
		$stored = $this->cache->load($key, $variableKey);
		if (!is_array($stored)) {
			$stored = [];
			$this->extracted++;
			foreach ($this->extract($file) as $append) {
				$stored[] = $append->toArray();
			}

			$this->cache->save($key, $variableKey, $stored);
		}

		$appends = [];
		foreach ($stored as $data) {
			$appends[] = EventAppend::fromArray($file, $data);
		}

		return $this->files[$file] = $appends;
	}

	/**
	 * @return list<EventAppend>
	 */
	private function extract(string $file): array
	{
		try {
			$ast = $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return [];
		}

		$appends = [];
		foreach ((new NodeFinder())->findInstanceOf($ast, ClassLike::class) as $class) {
			$className = DeclaredNames::ofClass($class);
			if ($className === null) {
				continue;
			}

			foreach ($class->getMethods() as $method) {
				foreach (self::bodyNodes($method->stmts ?? []) as $node) {
					foreach (self::appended($node) as [$receiver, $event, $handler]) {
						if (!CallableCreation::creates($handler)) {
							continue;
						}

						$origins = self::origins($receiver, $method, 0);
						if ($origins === []) {
							continue;
						}

						$appends[] = new EventAppend(
							$file,
							$className,
							$method->name->toString(),
							$method->getStartLine(),
							$event,
							$origins,
							$handler->getStartFilePos(),
							$receiver instanceof Variable && is_string($receiver->name) ? $receiver->name : null,
						);
					}
				}
			}
		}

		return $appends;
	}

	/**
	 * @param array<Node> $nodes
	 * @return list<Node>
	 */
	private static function bodyNodes(array $nodes): array
	{
		$found = [];
		foreach ($nodes as $node) {
			if ($node instanceof FunctionLike || $node instanceof ClassLike) {
				continue;
			}

			$found[] = $node;
			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				foreach (is_array($sub) ? $sub : [$sub] as $child) {
					if ($child instanceof Node) {
						foreach (self::bodyNodes([$child]) as $inner) {
							$found[] = $inner;
						}
					}
				}
			}
		}

		return $found;
	}

	/**
	 * @return list<array{Expr, string, Expr}> the object, the event and the handler of each append the node writes
	 */
	private static function appended(Node $node): array
	{
		if ($node instanceof Assign) {
			if ($node->var instanceof ArrayDimFetch && $node->var->dim === null) {
				$event = self::eventOf($node->var->var);

				return $event === null ? [] : [[$event[0], $event[1], $node->expr]];
			}

			$event = self::eventOf($node->var);
			if ($event === null || !$node->expr instanceof Expr\Array_) {
				return [];
			}

			$appends = [];
			foreach ($node->expr->items as $item) {
				$appends[] = [$event[0], $event[1], $item->value];
			}

			return $appends;
		}

		if (
			!$node instanceof FuncCall
			|| !$node->name instanceof Name
			|| strtolower($node->name->toString()) !== 'array_push'
			|| $node->isPartialFunctionApplication()
		) {
			return [];
		}

		$args = $node->getArgs();
		$event = isset($args[0]) ? self::eventOf($args[0]->value) : null;
		if ($event === null) {
			return [];
		}

		$appends = [];
		foreach ($args as $index => $arg) {
			if ($index > 0 && !$arg->unpack) {
				$appends[] = [$event[0], $event[1], $arg->value];
			}
		}

		return $appends;
	}

	/**
	 * @return array{Expr, string}|null
	 */
	private static function eventOf(Expr $expr): ?array
	{
		if (
			!$expr instanceof PropertyFetch
			|| !$expr->name instanceof Identifier
			|| preg_match('~^on[A-Z]~', $expr->name->toString()) !== 1
			|| ($expr->var instanceof Variable && $expr->var->name === 'this')
		) {
			return null;
		}

		return [$expr->var, $expr->name->toString()];
	}

	/**
	 * Where an expression's object may come from, as plain facts the handler source resolves to classes.
	 *
	 * @return list<list<string>>
	 */
	private static function origins(Expr $expr, ClassMethod $method, int $depth): array
	{
		if ($depth > self::MAX_DEPTH) {
			return [];
		}

		if ($expr instanceof New_ && $expr->class instanceof Name) {
			return [['new', $expr->class->toString()]];
		}

		$child = self::childPath($expr);
		if ($child !== null) {
			return [['child', $child]];
		}

		if (self::onThis($expr) && $expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
			return [['property', $expr->name->toString()]];
		}

		if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			return [['static', $expr->class->toString(), $expr->name->toString()]];
		}

		if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
			$origins = [];
			foreach (self::receiverOrigins($expr->var, $method, $depth) as $receiver) {
				$origins[] = ['call', $expr->name->toString(), ...$receiver];
			}

			return $origins;
		}

		if (!$expr instanceof Variable || !is_string($expr->name) || $expr->name === 'this') {
			return [];
		}

		return self::variableOrigins($expr->name, $method, $depth);
	}

	/**
	 * @return list<list<string>>
	 */
	private static function receiverOrigins(Expr $receiver, ClassMethod $method, int $depth): array
	{
		if ($receiver instanceof Variable && $receiver->name === 'this') {
			return [['this']];
		}

		return self::origins($receiver, $method, $depth + 1);
	}

	/**
	 * @return list<list<string>>
	 */
	private static function variableOrigins(string $name, ClassMethod $method, int $depth): array
	{
		$origins = [];
		foreach ($method->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				foreach (self::typeNames($param->type) as $type) {
					$origins[] = ['type', $type];
				}
			}
		}

		foreach (self::bodyNodes($method->stmts ?? []) as $node) {
			if ($node instanceof Assign && $node->var instanceof Variable && $node->var->name === $name) {
				foreach (self::origins($node->expr, $method, $depth + 1) as $origin) {
					if (!in_array($origin, $origins, true)) {
						$origins[] = $origin;
					}
				}
			}

			if (
				$node instanceof Return_
				&& $node->expr instanceof Variable
				&& $node->expr->name === $name
				&& strncmp($method->name->toString(), 'createComponent', 15) === 0
				&& strlen($method->name->toString()) > 15
			) {
				$origin = ['child', lcfirst(substr($method->name->toString(), 15))];
				if (!in_array($origin, $origins, true)) {
					$origins[] = $origin;
				}
			}
		}

		return $origins;
	}

	/**
	 * The path of `$this['a']['b']` and `$this->getComponent('a')` of literal names.
	 */
	private static function childPath(Expr $expr): ?string
	{
		$segments = [];
		while (true) {
			if ($expr instanceof ArrayDimFetch && ComponentPath::offsetName($expr->dim) !== null) {
				$segments[] = ComponentPath::offsetName($expr->dim);
				$expr = $expr->var;
			} elseif (
				$expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& strtolower($expr->name->toString()) === 'getcomponent'
				&& !$expr->isPartialFunctionApplication()
				&& isset($expr->getArgs()[0])
				&& $expr->getArgs()[0]->value instanceof String_
			) {
				$segments[] = $expr->getArgs()[0]->value->value;
				$expr = $expr->var;
			} else {
				break;
			}
		}

		return $segments !== [] && $expr instanceof Variable && $expr->name === 'this'
			? implode('-', array_reverse($segments))
			: null;
	}

	private static function onThis(Expr $expr): bool
	{
		return $expr instanceof PropertyFetch && $expr->var instanceof Variable && $expr->var->name === 'this';
	}

	/**
	 * @return list<string>
	 */
	private static function typeNames(?Node $type): array
	{
		if ($type instanceof NullableType) {
			return self::typeNames($type->type);
		}

		if ($type instanceof UnionType) {
			$names = [];
			foreach ($type->types as $inner) {
				foreach (self::typeNames($inner) as $name) {
					$names[] = $name;
				}
			}

			return $names;
		}

		return $type instanceof Name && !$type->isSpecialClassName() ? [$type->toString()] : [];
	}

}
