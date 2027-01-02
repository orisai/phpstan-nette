<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_values;
use function assert;
use function count;
use function explode;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function serialize;
use function sha1;
use function sort;
use function strlen;
use function strtolower;
use function substr;
use function usort;

/**
 * Every first-party method call per file: its site, its name and the classes its receiver may be, and the names
 * written where no call is read (strings, first-class callables, templates); cached per file under its content hash.
 *
 * @phpstan-type Receivers list<array{string, bool}>|null
 * @phpstan-type ClassContext array{name: string, final: bool, parent: string|null, properties: array<string, list<array{string, bool}>|null>}
 * @phpstan-type Facts array{calls: list<array{int, string, string|null, Receivers, bool}>, names: list<string>, any: bool}
 */
final class MethodCallIndex
{

	public const FORMAT_VERSION = 3;

	public const DYNAMIC = '*';

	private const CACHE_KEY = 'orisai-nette-method-calls-';

	private const IDENTIFIER = '[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*';

	private const NO_OBJECT_TYPES = ['null', 'false', 'true', 'bool', 'int', 'float', 'string', 'array', 'void', 'never'];

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private Cache $cache;

	private ConfiguredCalls $configured;

	private string $identity;

	/** @var array<string, Facts> */
	private array $files = [];

	/** @var array<string, list<array{string|null, Receivers, string, int, bool}>>|null */
	private ?array $byName = null;

	private ?ReceiverTypes $receiverTypes;

	/** @var array<string, true>|null */
	private ?array $named = null;

	private bool $any = false;

	/** @var array<string, string> */
	private array $values = [];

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
		ConfiguredCalls $configured,
		?PhpVersion $phpVersion = null,
		?string $codeVersion = null,
		?ReceiverTypes $receiverTypes = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->receiverTypes = $receiverTypes;
		$this->paths = $paths;
		$this->fileFinder = $fileFinder;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->configured = $configured;
		$this->identity = self::FORMAT_VERSION . '|' . ($codeVersion ?? LatteCodeVersion::get()) . '|'
			. ($phpVersion === null ? '' : $phpVersion->getVersionId());
	}

	/**
	 * How many files' facts this process extracted rather than read from the store.
	 */
	public function getExtracted(): int
	{
		return $this->extracted;
	}

	public function prime(string $file): void
	{
		$this->factsOf($file);
	}

	/**
	 * @param list<string> $files the first-party files the receivers are typed from, appended
	 * @return list<array{string|null, Receivers}> the site (null outside a named body) and the receivers of each call
	 */
	public function callsOf(string $name, array &$files = []): array
	{
		$this->load();

		$calls = [];
		foreach ($this->byName[strtolower($name)] ?? [] as [$site, $receivers, $file, $position, $typed]) {
			if ($receivers === null && $typed && $this->receiverTypes !== null) {
				$receivers = $this->receiverTypes->of($file, $position, $files);
			}

			$calls[] = [$site, $receivers];
		}

		return $calls;
	}

	/**
	 * The file and the position of the call of the site.
	 *
	 * @return array{string, int}|null
	 */
	public function locationOf(string $site): ?array
	{
		$this->load();
		$name = explode('#', $site)[1] ?? '';
		foreach ($this->byName[$name] ?? [] as [$at, , $file, $position]) {
			if ($at === $site) {
				return [$file, $position];
			}
		}

		return null; // @codeCoverageIgnore a site only stale result-cached collected data holds
	}

	/**
	 * Whether a string, a first-class callable, a template or a DI configuration names the method.
	 */
	public function isNamed(string $name): bool
	{
		$this->load();
		$name = strtolower($name);

		return isset($this->named[$name]) || isset($this->configured->methodNames()[$name]);
	}

	/**
	 * Whether a template calls a method by a name an expression gives.
	 */
	public function callsAny(): bool
	{
		$this->load();

		return $this->any;
	}

	/**
	 * The hash of what the possible callers of a method of the name are read from.
	 */
	public function valueOf(string $name): string
	{
		$name = strtolower($name);

		return $this->values[$name] ??= sha1(serialize([
			$this->sortedCalls($name),
			$this->sortedCalls(self::DYNAMIC),
			$this->sortedCalls(PossibleCallers::REFLECTED_METHODS),
			$this->isNamed($name),
			$this->callsAny(),
		]));
	}

	/**
	 * The site of the call ending at the position of the file (a call holding another starts where it does).
	 *
	 * @return string|null null where none is indexed
	 */
	public function siteAt(string $file, int $position): ?string
	{
		foreach ($this->factsOf($file)['calls'] as [$at, , $site]) {
			if ($at === $position) {
				return $site;
			}
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	private function sortedCalls(string $name): array
	{
		$calls = [];
		foreach ($this->callsOf($name) as $call) {
			$calls[] = serialize($call);
		}

		sort($calls);

		return $calls;
	}

	/** Arranges the calls of every analysed file by name, once per process and the ones forked from it. */
	public function load(): void
	{
		if ($this->byName !== null && $this->named !== null) {
			return;
		}

		$byName = [];
		$named = [];
		$any = false;
		$files = $this->replacement->analysedFiles($this->fileFinder->findFiles($this->paths)->getFiles());
		sort($files);
		foreach ($files as $file) {
			$facts = $this->factsOf($file);
			foreach ($facts['calls'] as [$position, $name, $site, $receivers, $typed]) {
				$byName[$name][] = [$site, $receivers, $file, $position, $typed];
			}

			foreach ($facts['names'] as $name) {
				$named[$name] = true;
			}

			$any = $any || $facts['any'];
		}

		$this->byName = $byName;
		$this->named = $named;
		$this->any = $any;
		$this->files = [];
	}

	/**
	 * @return Facts
	 */
	private function factsOf(string $file): array
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$code = @file_get_contents($file);
		if (!is_string($code)) {
			return $this->files[$file] = ['calls' => [], 'names' => [], 'any' => false]; // @codeCoverageIgnore a listed file deleted or unreadable mid-run
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity . '|' . sha1($code);
		$stored = $this->cache->load($key, $variableKey);
		if (!is_array($stored)) {
			$stored = substr($file, -6) === '.latte' ? self::templateFacts($code) : $this->extract($file);
			$this->extracted++;
			$this->cache->save($key, $variableKey, $stored);
		}

		/** @var Facts $stored */
		return $this->files[$file] = $stored;
	}

	/**
	 * The calls a template's source spells: `->name(`, `::name(`, quoted names inside tags and n:attributes.
	 *
	 * @return Facts
	 */
	private static function templateFacts(string $code): array
	{
		$names = [];
		preg_match_all('~(?:->|::)\s*(' . self::IDENTIFIER . ')\s*\(~', $code, $matches);
		foreach ($matches[1] as $name) {
			$names[strtolower($name)] = true;
		}

		foreach (self::tagSpans($code) as $span) {
			foreach (self::quotedNames($span) as $name) {
				$names[$name] = true;
			}
		}

		$names = array_keys($names);
		sort($names);

		return [
			'calls' => [],
			'names' => $names,
			'any' => preg_match('~(?:->|::)\s*(?:\$|\{)[^()]*\(~', $code) === 1,
		];
	}

	/**
	 * The text of every tag (nested braces included) and n:attribute value of a template.
	 *
	 * @return list<string>
	 */
	private static function tagSpans(string $code): array
	{
		$spans = [];
		$length = strlen($code);
		for ($i = 0; $i < $length; $i++) {
			if (
				$code[$i] !== '{'
				|| $i + 1 >= $length
				|| in_array($code[$i + 1], [' ', "\t", "\n", "\r", '}'], true)
			) {
				continue;
			}

			$depth = 0;
			$end = $i;
			while ($end < $length) {
				if ($code[$end] === '{') {
					$depth++;
				} elseif ($code[$end] === '}') {
					$depth--;
					if ($depth === 0) {
						break;
					}
				}

				$end++;
			}

			$spans[] = substr($code, $i, $end - $i + 1);
			$i = $end;
		}

		preg_match_all('~\bn:[\w:-]+\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~', $code, $matches);
		foreach ($matches[1] as $index => $double) {
			$spans[] = $double . $matches[2][$index];
		}

		return $spans;
	}

	/**
	 * @return list<string>
	 */
	private static function quotedNames(string $code): array
	{
		$names = [];
		preg_match_all(
			'~([\'"])(?:\\\\?[A-Za-z_][\\\\A-Za-z0-9_]*::)?(' . self::IDENTIFIER . ')\1~',
			$code,
			$matches,
		);
		foreach ($matches[2] as $name) {
			$names[] = strtolower($name);
		}

		return $names;
	}

	/**
	 * @return Facts
	 */
	private function extract(string $file): array
	{
		try {
			$ast = $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return ['calls' => [], 'names' => [], 'any' => false];
		}

		$finder = new NodeFinder();
		$classes = $functions = $called = $arrays = $strings = [];
		$finder->find(
			$ast,
			static function (Node $node) use (&$classes, &$functions, &$called, &$arrays, &$strings): bool {
				if ($node instanceof String_) {
					$strings[] = $node;
				} elseif (self::isCall($node)) {
					$called[] = $node;
				} elseif ($node instanceof Array_) {
					$arrays[] = $node;
				} elseif ($node instanceof ClassLike) {
					$classes[] = $node;
				} elseif ($node instanceof Function_) {
					$functions[] = $node;
				}

				return false;
			},
		);
		$sites = [];
		$receivers = [];
		foreach ($classes as $class) {
			$className = DeclaredNames::ofClass($class);
			if ($className === null) {
				continue;
			}

			$context = $class instanceof Class_ ? self::classContext($class, $className) : null;
			foreach ($class->getMethods() as $method) {
				self::bodySites(
					$finder,
					$method->stmts ?? [],
					$className . '::' . strtolower($method->name->toString()),
					$sites,
				);
				self::bodyReceivers($method, $context, $method->isStatic() ? null : $context, $receivers);
			}
		}

		foreach ($functions as $function) {
			self::bodySites(
				$finder,
				$function->stmts,
				'function:' . strtolower(DeclaredNames::ofFunction($function)),
				$sites,
			);
			self::bodyReceivers($function, null, null, $receivers);
		}

		$calls = [];
		$names = [];
		foreach ($called as $call) {
			assert($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall);
			$name = $call->name instanceof Identifier ? strtolower($call->name->toString()) : self::DYNAMIC;
			if ($call->isPartialFunctionApplication() && $name !== self::DYNAMIC) {
				$names[$name] = true;

				continue;
			}

			$position = $call->getEndFilePos();
			$calls[] = [
				$position,
				$name,
				$name === self::DYNAMIC ? null : $sites[$position] ?? null,
				array_key_exists($position, $receivers) ? $receivers[$position] : null,
				!$call instanceof StaticCall || $call->class instanceof Expr,
			];
		}

		foreach ($arrays as $array) {
			$callable = self::builtCallable($array);
			if ($callable !== null) {
				$calls[] = [$array->getEndFilePos(), self::DYNAMIC, null, self::receiversOfCallable($callable), false];
			}
		}

		foreach ($strings as $string) {
			foreach (self::quotedNames("'" . $string->value . "'") as $name) {
				$names[$name] = true;
			}

			preg_match_all('~(?:->|::)\s*(' . self::IDENTIFIER . ')\s*\(~', $string->value, $matches);
			foreach ($matches[1] as $name) {
				$names[strtolower($name)] = true;
			}
		}

		usort($calls, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
		$names = array_keys($names);
		sort($names);

		return ['calls' => $calls, 'names' => $names, 'any' => false];
	}

	/**
	 * @param array<Node> $stmts
	 * @param array<int, string> $sites
	 */
	private static function bodySites(NodeFinder $finder, array $stmts, string $body, array &$sites): void
	{
		$calls = $finder->find($stmts, static fn (Node $node): bool => self::isNamedCall($node));
		usort($calls, static fn (Node $a, Node $b): int => $a->getStartFilePos() <=> $b->getStartFilePos());
		$ordinals = [];
		foreach ($calls as $call) {
			assert($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall);
			assert($call->name instanceof Identifier);
			$name = strtolower($call->name->toString());
			$ordinal = $ordinals[$name] ?? 0;
			$ordinals[$name] = $ordinal + 1;
			$sites[$call->getEndFilePos()] ??= $body . '#' . $name . '#' . $ordinal;
		}
	}

	/**
	 * The classes `$this`, `self`, `static` and `parent` stand for in a method, and its class's declared property types.
	 *
	 * @return ClassContext
	 */
	private static function classContext(Class_ $class, string $className): array
	{
		$context = [
			'name' => $className,
			'final' => $class->isFinal(),
			'parent' => $class->extends === null ? null : $class->extends->toString(),
			'properties' => [],
		];
		$properties = [];
		foreach ($class->getProperties() as $property) {
			foreach ($property->props as $item) {
				$properties[$item->name->toString()] = self::receiversOfType($property->type, $context);
			}
		}

		$constructor = $class->getMethod('__construct');
		foreach ($constructor === null ? [] : $constructor->params as $param) {
			if ($param->flags !== 0 && $param->var instanceof Variable && is_string($param->var->name)) {
				$properties[$param->var->name] = self::receiversOfType($param->type, $context);
			}
		}

		$context['properties'] = $properties;

		return $context;
	}

	/**
	 * The receivers of the calls a function-like holds, by the call's end position; null where the code does not say.
	 *
	 * @param ClassContext|null $class
	 * @param ClassContext|null $object
	 * @param array<int, Receivers> $receivers
	 */
	private static function bodyReceivers(
		FunctionLike $function,
		?array $class,
		?array $object,
		array &$receivers
	): void
	{
		$params = self::stableParameters($function, $class);
		$body = $function instanceof ArrowFunction ? [$function->expr] : $function->getStmts() ?? [];
		foreach ($body as $node) {
			self::walkReceivers($node, $class, $object, $params, $receivers);
		}
	}

	/**
	 * @param ClassContext|null $class
	 * @param ClassContext|null $object
	 * @param array<string, Receivers> $params
	 * @param array<int, Receivers> $receivers
	 */
	private static function walkReceivers(
		Node $node,
		?array $class,
		?array $object,
		array $params,
		array &$receivers
	): void
	{
		if ($node instanceof ClassLike) {
			return;
		}

		if ($node instanceof Closure || $node instanceof ArrowFunction) {
			self::bodyReceivers($node, null, null, $receivers);

			return;
		}

		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			$receivers[$node->getEndFilePos()] = self::receiversOf($node->var, $class, $object, $params);
		} elseif ($node instanceof StaticCall) {
			$receivers[$node->getEndFilePos()] = $node->class instanceof Name
				? self::receiversOfName($node->class, $class, true)
				: null;
		}

		foreach ($node->getSubNodeNames() as $subNode) {
			// @phpstan-ignore property.dynamicName
			$value = $node->$subNode;
			foreach (is_array($value) ? $value : [$value] as $child) {
				if ($child instanceof Node) {
					self::walkReceivers($child, $class, $object, $params, $receivers);
				}
			}
		}
	}

	/**
	 * @param ClassContext|null $class
	 * @param ClassContext|null $object
	 * @param array<string, Receivers> $params
	 * @return Receivers
	 */
	private static function receiversOf(Expr $expr, ?array $class, ?array $object, array $params): ?array
	{
		if ($expr instanceof Variable && is_string($expr->name)) {
			if ($expr->name === 'this') {
				return $object === null ? null : [[$object['name'], $object['final']]];
			}

			return array_key_exists($expr->name, $params) ? $params[$expr->name] : null;
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $object !== null
			&& $expr->name instanceof Identifier
			&& array_key_exists($expr->name->toString(), $object['properties'])
		) {
			return $object['properties'][$expr->name->toString()];
		}

		if ($expr instanceof New_ && $expr->class instanceof Name) {
			return self::receiversOfName($expr->class, $class, true);
		}

		return null;
	}

	/**
	 * The class a name stands for, exact where no subclass can be the object.
	 *
	 * @param ClassContext|null $class
	 * @return Receivers
	 */
	private static function receiversOfName(Name $name, ?array $class, bool $exact): ?array
	{
		$lower = $name->toLowerString();
		if ($lower === 'self' || $lower === 'static') {
			return $class === null
				? null
				: [[$class['name'], $class['final'] || ($exact && $lower === 'self')]];
		}

		if ($lower === 'parent') {
			return $class === null || $class['parent'] === null ? null : [[$class['parent'], $exact]];
		}

		return [[ltrim($name->toString(), '\\'), $exact]];
	}

	/**
	 * @param ClassContext|null $class
	 * @return Receivers the classes a declared type may hold an object of
	 */
	private static function receiversOfType(?Node $type, ?array $class): ?array
	{
		if ($type instanceof NullableType) {
			return self::receiversOfType($type->type, $class);
		}

		if ($type instanceof UnionType || $type instanceof IntersectionType) {
			$receivers = [];
			foreach ($type->types as $member) {
				$memberReceivers = self::receiversOfType($member, $class);
				if ($memberReceivers === null) {
					return null;
				}

				$receivers = array_merge($receivers, $memberReceivers);
			}

			return $receivers;
		}

		if ($type instanceof Identifier) {
			return in_array($type->toLowerString(), self::NO_OBJECT_TYPES, true) ? [] : null;
		}

		if ($type instanceof Name) {
			return self::receiversOfName($type, $class, false);
		}

		return null;
	}

	/**
	 * The parameters a function-like never writes, nor passes as an argument, with their declared types.
	 *
	 * @param ClassContext|null $class
	 * @return array<string, Receivers>
	 */
	private static function stableParameters(FunctionLike $function, ?array $class): array
	{
		$params = [];
		foreach ($function->getParams() as $param) {
			if (
				!$param->byRef
				&& !$param->variadic
				&& $param->type !== null
				&& $param->var instanceof Variable
				&& is_string($param->var->name)
			) {
				$params[$param->var->name] = self::receiversOfType($param->type, $class);
			}
		}

		if ($params === []) {
			return [];
		}

		$body = $function instanceof ArrowFunction ? [$function->expr] : $function->getStmts() ?? [];
		$written = [];
		foreach ((new NodeFinder())->find($body, static fn (Node $node): bool => true) as $node) {
			if (
				($node instanceof Variable && !is_string($node->name))
				|| $node instanceof Include_
				|| $node instanceof Eval_
				|| (
					$node instanceof FuncCall
					&& $node->name instanceof Name
					&& in_array($node->name->toLowerString(), ['extract', 'parse_str'], true)
				)
			) {
				return [];
			}

			foreach (self::writtenBy($node) as $target) {
				foreach (self::variablesIn($target) as $name) {
					$written[$name] = true;
				}
			}
		}

		foreach (array_keys($written) as $name) {
			unset($params[$name]);
		}

		return $params;
	}

	/**
	 * @return list<Node>
	 */
	private static function writtenBy(Node $node): array
	{
		if ($node instanceof AssignRef) {
			return [$node->var, $node->expr];
		}

		if ($node instanceof Assign || $node instanceof AssignOp) {
			return [$node->var];
		}

		if ($node instanceof Foreach_) {
			return $node->keyVar === null ? [$node->valueVar] : [$node->valueVar, $node->keyVar];
		}

		if ($node instanceof Unset_ || $node instanceof Global_) {
			return array_values($node->vars);
		}

		if ($node instanceof Static_) {
			$targets = [];
			foreach ($node->vars as $var) {
				$targets[] = $var->var;
			}

			return $targets;
		}

		if ($node instanceof Closure) {
			$targets = [];
			foreach ($node->uses as $use) {
				if ($use->byRef) {
					$targets[] = $use->var;
				}
			}

			return $targets;
		}

		if ($node instanceof Arg || ($node instanceof ArrayItem && $node->byRef)) {
			return [$node->value];
		}

		return [];
	}

	/**
	 * The variables an assignment target names directly or by destructuring.
	 *
	 * @return list<string>
	 */
	private static function variablesIn(Node $target): array
	{
		if ($target instanceof Variable) {
			return is_string($target->name) ? [$target->name] : [];
		}

		if (!$target instanceof List_ && !$target instanceof Array_) {
			return [];
		}

		$names = [];
		foreach ($target->items as $item) {
			if ($item !== null) {
				$names = array_merge($names, self::variablesIn($item->value));
			}
		}

		return $names;
	}

	/**
	 * The receiver of a callable array whose method name is built by concatenation or interpolation.
	 */
	private static function builtCallable(Array_ $array): ?Expr
	{
		if (count($array->items) !== 2) {
			return null;
		}

		[$first, $second] = array_values($array->items);
		if (
			$first->key !== null
			|| $second->key !== null
			|| !($second->value instanceof Concat || $second->value instanceof InterpolatedString)
		) {
			return null;
		}

		return $first->value;
	}

	/**
	 * @return Receivers
	 */
	private static function receiversOfCallable(Expr $expr): ?array
	{
		if ($expr instanceof String_) {
			return [[ltrim($expr->value, '\\'), true]];
		}

		if (
			$expr instanceof ClassConstFetch
			&& $expr->class instanceof Name
			&& !$expr->class->isSpecialClassName()
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === 'class'
		) {
			return [[$expr->class->toString(), true]];
		}

		return null;
	}

	private static function isCall(Node $node): bool
	{
		return $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall;
	}

	private static function isNamedCall(Node $node): bool
	{
		return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			&& $node->name instanceof Identifier;
	}

}
