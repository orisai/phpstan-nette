<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Closure as PhpClosure;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\ExpressionResultStorage;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Analyser\StatementContext;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Dependency\DependencyResolver;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\CallableType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\LateResolvableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function array_values;
use function assert;
use function count;
use function file_get_contents;
use function get_class;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function ksort;
use function serialize;
use function sha1;
use function sha1_file;
use function sort;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function usort;
use const SORT_STRING;

// The type of a value PHP code assigns to a template, as PHPStan's own scope gives it at the expression: a per-body
// scope pass over the method, function or script holding it, entered for the class declaring it, projected through
// describe(). Every assigned value, array item, argument and variable a method is called on of the body is typed in
// the one pass and kept under a key of the body's source and the PHPStan configuration; the entry is valid while the
// files PHPStan records the pass depends on, the rest of the file (but the other bodies) and the values extensions
// declared through DependencyTracker stay the same. A description is turned back into a type, so a trace reading a kept entry and one
// computing it agree.
final class ScopeValueTyper implements ExpressionTypes
{

	private const FORMAT_VERSION = 5;

	private const NODE_PREFIX = 'scope-values|';

	private const NO_HASH = "\0missing";

	private const SCRIPT = 'script';

	private const METHOD = 'method';

	private const FUNCTION = 'function';

	private NodeScopeResolver $nodeScopeResolver;

	private ScopeFactory $scopeFactory;

	private ReflectionProvider $reflectionProvider;

	private DependencyResolver $dependencyResolver;

	private ValueDependencyCollector $valueDependencyCollector;

	private Parser $parser;

	private TypeStringResolver $typeStringResolver;

	private PhpstanConfigSalt $salt;

	private ValueDependencyLog $valueDependencies;

	private ?LatteAnalysisCache $cache;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	/** @var array<string, array{start: int, types: array<string, string>, files: array<string, string>, values: list<array{string, string, string}>, consulted?: list<string>}> */
	private array $bodies = [];

	/** @var array<string, list<array{int, array<string, bool>, array{start: int, types: array<string, string>, files: array<string, string>, values: list<array{string, string, string}>}, list<string>, list<string>}>> */
	private array $contextual = [];

	private OpenQuestions $questions;

	/** @var array<string, Type> */
	private array $parsed = [];

	/** @var (PhpClosure(string): bool)|null */
	private ?PhpClosure $isFirstParty = null;

	public function __construct(
		NodeScopeResolver $nodeScopeResolver,
		ScopeFactory $scopeFactory,
		ReflectionProvider $reflectionProvider,
		DependencyResolver $dependencyResolver,
		ValueDependencyCollector $valueDependencyCollector,
		Parser $parser,
		TypeStringResolver $typeStringResolver,
		PhpstanConfigSalt $salt,
		ValueDependencyLog $valueDependencies,
		?LatteAnalysisCache $cache = null,
		?BootstrapFilesLoader $bootstrapFilesLoader = null,
		?OpenQuestions $questions = null
	)
	{
		$this->questions = $questions ?? new OpenQuestions();
		$this->nodeScopeResolver = $nodeScopeResolver;
		$this->scopeFactory = $scopeFactory;
		$this->reflectionProvider = $reflectionProvider;
		$this->dependencyResolver = $dependencyResolver;
		$this->valueDependencyCollector = $valueDependencyCollector;
		$this->parser = $parser;
		$this->typeStringResolver = $typeStringResolver;
		$this->salt = $salt;
		$this->valueDependencies = $valueDependencies;
		$this->cache = $cache;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
	}

	// The typer of a trace whose read set holds first-party files only: a vendor declaration changes with the installed
	// packages, which the configuration's salt holds.

	/**
	 * @param PhpClosure(string): bool $isFirstParty
	 */
	public function forBoundary(PhpClosure $isFirstParty): self
	{
		$typer = clone $this;
		$typer->isFirstParty = $isFirstParty;

		return $typer;
	}

	public static function codeVersion(): string
	{
		return sha1(self::FORMAT_VERSION . "\0" . LatteCodeVersion::get());
	}

	/**
	 * @param list<string> $readSet
	 */
	public function typeOf(Expr $expr, Frame $frame, array &$readSet): Type
	{
		$start = $expr->getAttribute('startFilePos');
		$end = $expr->getAttribute('endFilePos');
		if (!is_int($start) || !is_int($end)) {
			return new MixedType();
		}

		$body = $this->body($frame->getFile(), $start, $end, $frame);
		if ($body === null) {
			return new MixedType();
		}

		foreach (array_keys($body['files']) as $file) {
			if ($this->isFirstParty === null || ($this->isFirstParty)($file)) {
				$readSet[] = $file;
			}
		}

		$this->valueDependencies->record($body['values']);

		$description = $body['types'][self::key(get_class($expr), $start - $body['start'], $end - $body['start'])]
			?? 'mixed';

		return $this->parsed[$description] ??= $this->parse($description);
	}

	// The type as a PHPDoc type of the template's global namespace, PHPStan's precise description with the exact
	// literal types: `static` and `$this` as their class, a template type as its bound, a late-resolvable type
	// resolved, an error, a value that is never, a callable without a signature or a `Closure` object as mixed (a
	// missing type in the template's own declarations), an array of unknown items as `array<mixed>`, and anything the
	// template's PHPDoc cannot spell back (a subtracted type, an internal marker) as mixed. The explicit never sealing
	// an array shape stays, or the shape would come back unsealed.
	public static function describe(Type $type, ?TypeStringResolver $readBack = null): string
	{
		if ($type instanceof NeverType) {
			return 'mixed';
		}

		$plain = TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if ($type instanceof StaticType) {
				return $type->getStaticObjectType();
			}

			if ($type instanceof TemplateType) {
				return $traverse($type->getBound());
			}

			if ($type instanceof LateResolvableType) {
				return $traverse($type->resolve());
			}

			// A callable without a signature would be a missing type in the template's own declarations.
			if (
				$type instanceof ErrorType
				|| ($type instanceof NeverType && !$type->isExplicit())
				|| $type instanceof CallableType
				|| ($type instanceof ObjectType && $type->getClassName() === PhpClosure::class)
			) {
				return new MixedType();
			}

			$traversed = $traverse($type);
			if ($traversed instanceof ArrayType) {
				$item = $traversed->getItemType();

				return $item instanceof MixedType && !$item->isExplicitMixed()
					? new ArrayType($traversed->getKeyType(), new MixedType(true))
					: $traversed;
			}

			return $traversed;
		});

		$description = $plain->describe(VerbosityLevel::precise());
		if (
			strpos($description, '*') !== false
			|| strpos($description, '@') !== false
			|| PhpDocTypeQualifier::parse($description) === null
			|| ($readBack !== null && !self::readsBack($description, $plain, $readBack))
		) {
			return 'mixed';
		}

		return $description;
	}

	// A description is kept only when it reads back as a supertype of the type it describes: a name in it may be a type
	// alias of the class it came from (a recursive one PHPStan prints by name), which the template's global namespace
	// reads as a class.
	public static function readsBack(string $description, Type $type, TypeStringResolver $resolver): bool
	{
		try {
			$read = $resolver->resolve($description);
		} catch (Throwable $e) {
			return false;
		}

		return $read->isSuperTypeOf($type)->yes();
	}

	public function describeReadable(Type $type): string
	{
		return self::describe($type, $this->typeStringResolver);
	}

	private static function key(string $class, int $start, int $end): string
	{
		return $class . '@' . $start . '-' . $end;
	}

	private function parse(string $description): Type
	{
		try {
			return $this->typeStringResolver->resolve($description);
		} catch (Throwable $e) {
			return new MixedType();
		}
	}

	/**
	 * @return array{start: int, types: array<string, string>, files: array<string, string>, values: list<array{string, string, string}>, consulted?: list<string>}|null
	 */
	private function body(string $file, int $start, int $end, Frame $frame): ?array
	{
		return $this->questions->settling(fn (): array => $this->bodyOnce($file, $start, $end, $frame));
	}

	/**
	 * @return array{array{start: int, types: array<string, string>, files: array<string, string>, values: list<array{string, string, string}>, consulted?: list<string>}|null, bool}
	 */
	private function bodyOnce(string $file, int $start, int $end, Frame $frame): array
	{
		try {
			$ast = $this->parser->parseFile($file);
		} catch (Throwable $e) {
			return [null, false];
		}

		[$kind, $classLike, $top] = self::locate($ast, $start, $end);
		$scopeClass = null;
		$usingClass = null;
		if ($classLike !== null) {
			$scopeClass = DeclaredNames::ofClass($classLike);
			if ($scopeClass === null) {
				return [null, false];
			}

			if ($classLike instanceof Stmt\Trait_) {
				$usingClass = $frame->isFree() || $frame->getLexicalClass()->isTrait()
					? ($frame->isFree() ? null : $frame->getEntryClass()->getName())
					: $frame->getLexicalClass()->getName();
				if ($usingClass === null) {
					return [null, false];
				}
			}
		}

		$topStart = $top === null ? 0 : (int) $top->getAttribute('startFilePos');
		$memoKey = $file . "\0" . $kind . "\0" . $topStart . "\0" . $scopeClass . "\0" . $usingClass;
		if (
			array_key_exists($memoKey, $this->bodies)
			&& $this->answersHere($this->bodies[$memoKey]['consulted'] ?? [])
		) {
			foreach ($this->bodies[$memoKey]['consulted'] ?? [] as $question) {
				$this->questions->ask($question);
			}

			return [$this->bodies[$memoKey], false];
		}

		foreach ($this->contextual[$memoKey] ?? [] as [$generation, $consulted, $variant, $cut, $taint]) {
			if (
				$generation === $this->questions->generation()
				&& $this->questions->valid($taint)
				&& $this->matchesHere($consulted + array_fill_keys($cut, true))
			) {
				foreach (array_keys($consulted + array_fill_keys($cut, true)) as $question) {
					$this->questions->ask($question);
				}

				if ($taint !== []) {
					$this->questions->taint($taint);
				}

				return [$variant, false];
			}
		}

		$source = file_get_contents($file);
		if ($source === false) {
			return [null, false];
		}

		$bodyText = $top === null
			? $source
			: substr($source, $topStart, (int) $top->getAttribute('endFilePos') - $topStart + 1);
		$cacheKey = sha1(serialize([
			self::FORMAT_VERSION,
			$this->salt->get(),
			$file,
			$kind,
			$scopeClass,
			$usingClass,
			$bodyText,
		]));
		$context = self::context($source, $ast, $top);

		$stored = $this->cache === null
			? null
			: $this->cache->readContentAddressed(
				$cacheKey,
				self::NODE_PREFIX . $file,
			);
		if ($stored !== null && $this->isFresh($stored, $context) && $this->answersHere($stored['consulted'] ?? [])) {
			/** @var array<string, string> $types */
			$types = $stored['types'];
			/** @var array<string, string> $files */
			$files = $stored['files'];
			/** @var list<array{string, string, string}> $values */
			$values = $stored['values'];
			/** @var list<string> $consulted */
			$consulted = $stored['consulted'];

			return [$this->bodies[$memoKey] = ['start' => $topStart, 'types' => $types, 'files' => $files, 'values' => $values, 'consulted' => $consulted], false];
		}

		$generation = $this->questions->generation();
		$this->questions->enter("pass\0" . $memoKey, false);
		$this->questions->computing('scope pass');
		try {
			$computed = $this->compute($file, $ast, $kind, $classLike, $top, $scopeClass, $usingClass, $topStart);
		} catch (Throwable $e) {
			$this->questions->leave();

			throw $e;
		}

		[$settled, $consulted] = $this->questions->leave();
		$cut = $this->questions->lastCut();
		$taint = $this->questions->lastTaint();

		if ($computed !== null && !$this->questions->lastStorable()) {
			$this->contextual[$memoKey][] = [$generation, $consulted, $computed, $cut, $taint];

			return [$computed, !$settled];
		}

		if ($computed === null) {
			return [$this->bodies[$memoKey] = ['start' => $topStart, 'types' => [], 'files' => [$file => self::hash(
				$file,
			)], 'values' => []], false];
		}

		if ($this->cache !== null) {
			$this->cache->writeContentAddressed($cacheKey, self::NODE_PREFIX . $file, [
				'formatVersion' => self::FORMAT_VERSION,
				'context' => $context,
				'types' => $computed['types'],
				'files' => $computed['files'],
				'values' => $computed['values'],
				'consulted' => array_keys($consulted),
			]);
		}

		return [$this->bodies[$memoKey] = $computed + ['consulted' => array_keys($consulted)], false];
	}

	// A pass consulting a question cut where it ran is kept only where the same questions are cut, within one
	// generation of the open questions, and never stored. A pass that consulted no cut question is valid where none of the questions it consulted is cut, as it would
	// answer otherwise there.

	/**
	 * @param array<mixed> $consulted
	 */
	private function answersHere(array $consulted): bool
	{
		foreach ($consulted as $key) {
			if (!is_string($key) || $this->questions->isCut($key)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, bool> $consulted
	 */
	private function matchesHere(array $consulted): bool
	{
		foreach ($consulted as $key => $cut) {
			if ($this->questions->isCut($key) !== $cut) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<mixed> $stored
	 */
	private function isFresh(array $stored, string $context): bool
	{
		if (
			($stored['formatVersion'] ?? null) !== self::FORMAT_VERSION
			|| ($stored['context'] ?? null) !== $context
			|| !is_array($stored['types'] ?? null)
			|| !is_array($stored['files'] ?? null)
			|| !is_array($stored['consulted'] ?? null)
		) {
			return false;
		}

		foreach ($stored['files'] as $file => $hash) {
			if (!is_string($file) || $hash !== self::hash($file)) {
				return false;
			}
		}

		return $this->valueDependencies->isCurrent($stored['values'] ?? null);
	}

	private static function hash(string $file): string
	{
		$hash = is_file($file) ? sha1_file($file) : false;

		return $hash === false ? self::NO_HASH : $hash;
	}

	// The file without the bodies of its other methods and functions, a constructor's aside: what of its own file the
	// body's types can read is its declarations, and a private property without a type is inferred from the
	// constructor.

	/**
	 * @param array<Node> $ast
	 */
	private static function context(string $source, array $ast, ?Node $top): string
	{
		if ($top === null) {
			return sha1($source);
		}

		$ranges = [];
		foreach ((new NodeFinder())->find(
			$ast,
			static fn (Node $node): bool => $node instanceof ClassMethod || $node instanceof Function_,
		) as $body) {
			if (
				!$body instanceof ClassMethod && !$body instanceof Function_
				|| $body === $top
				|| ($body instanceof ClassMethod && strtolower($body->name->toString()) === '__construct')
				|| $body->stmts === null
				|| $body->stmts === []
			) {
				continue;
			}

			$first = $body->stmts[0]->getAttribute('startFilePos');
			$last = $body->stmts[count($body->stmts) - 1]->getAttribute('endFilePos');
			if (is_int($first) && is_int($last)) {
				$ranges[] = [$first, $last];
			}
		}

		usort($ranges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
		$kept = '';
		$offset = 0;
		foreach ($ranges as [$first, $last]) {
			if ($first < $offset) {
				continue;
			}

			$kept .= substr($source, $offset, $first - $offset) . "\0";
			$offset = $last + 1;
		}

		return sha1($kept . substr($source, $offset));
	}

	/**
	 * @param array<Node> $ast
	 * @return array{string, ClassLike|null, ClassMethod|Function_|null}
	 */
	private static function locate(array $ast, int $start, int $end): array
	{
		$best = null;
		$bestClass = null;
		foreach ((new NodeFinder())->findInstanceOf($ast, ClassLike::class) as $classLike) {
			foreach ($classLike->getMethods() as $method) {
				if ($method->getAttribute('startFilePos') <= $start && $method->getAttribute('endFilePos') >= $end) {
					$best = $method;
					$bestClass = $classLike;
				}
			}
		}

		if ($best !== null) {
			return [self::METHOD, $bestClass, $best];
		}

		foreach ((new NodeFinder())->findInstanceOf($ast, Function_::class) as $function) {
			if ($function->getAttribute('startFilePos') <= $start && $function->getAttribute('endFilePos') >= $end) {
				$best = $function;
			}
		}

		return $best === null ? [self::SCRIPT, null, null] : [self::FUNCTION, null, $best];
	}

	/**
	 * @param array<Node> $ast
	 * @param ClassMethod|Function_|null $top
	 * @return array{start: int, types: array<string, string>, files: array<string, string>, values: list<array{string, string, string}>}|null
	 */
	private function compute(
		string $file,
		array $ast,
		string $kind,
		?ClassLike $classLike,
		?Node $top,
		?string $scopeClass,
		?string $usingClass,
		int $topStart
	): ?array
	{
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		$wanted = self::wanted($top === null ? $ast : [$top]);
		$collected = [];
		$callback = static function (Node $node, Scope $scope) use (&$collected, $wanted): void {
			if (!$node instanceof Expr) {
				return;
			}

			$start = $node->getAttribute('startFilePos');
			$end = $node->getAttribute('endFilePos');
			if (!is_int($start) || !is_int($end)) {
				return;
			}

			$key = get_class($node) . '@' . $start . '-' . $end;
			if (isset($wanted[$key])) {
				$collected[$key][] = $scope->getType($node);
			}
		};

		$saved = $this->detachCollector();
		$this->valueDependencyCollector->startFile($file);
		try {
			$scope = $this->scopeFactory->create(ScopeContext::create($file));
			if ($kind === self::SCRIPT) {
				$dependencies = $this->nodeScopeResolver->processFileNodes($ast, $scope, $callback);
			} else {
				$namespaced = $classLike !== null
					? $scopeClass
					: ($top instanceof Function_ ? DeclaredNames::ofFunction($top) : null);
				$separator = $namespaced === null ? false : strrpos($namespaced, '\\');
				if ($namespaced !== null && $separator !== false) {
					$scope = $scope->enterNamespace(substr($namespaced, 0, $separator));
				}

				if ($scopeClass !== null) {
					$scope = $usingClass !== null
						? $scope->enterClass($this->reflectionProvider->getClass($usingClass))
						->enterTrait($this->reflectionProvider->getClass($scopeClass))
						: $scope->enterClass($this->reflectionProvider->getClass($scopeClass));
				}

				if ($usingClass !== null && $top instanceof ClassMethod && $scopeClass !== null) {
					$top = $this->asUsed($top, $scopeClass, $usingClass);
				}

				$parent = $classLike ?? $top;
				assert($parent !== null && $top !== null);
				$walkScope = $scope->toWalkScope();
				$storage = new ExpressionResultStorage();
				$walkScope->pushExpressionResultStorage($storage);
				$gatherers = $this->nodeScopeResolver->suspendNodeGatherers();
				try {
					$dependencies = $this->nodeScopeResolver->processStmtNodesInternal(
						$parent,
						[$top],
						$walkScope,
						$storage,
						$callback,
						StatementContext::createTopLevel(),
					)->getDependencies();
				} finally {
					$this->nodeScopeResolver->restoreNodeGatherers($gatherers);
					$walkScope->popExpressionResultStorage();
				}
			}

			$resolved = $this->dependencyResolver->resolveFileDependencies($dependencies, []);
			foreach ($resolved->getClassReflections() as $classReflection) {
				$this->valueDependencyCollector->noteClassDependency($classReflection);
			}
		} catch (Throwable $e) {
			$this->valueDependencyCollector->finishFile();
			$this->restoreCollector($saved);

			return null;
		}

		$valueDependencies = $this->valueDependencyCollector->finishFile();
		$this->restoreCollector($saved);

		$files = [$file => self::hash($file)];
		$dependencyFiles = [];
		foreach ([...$resolved->getFileDependencies(), ...$resolved->getUsedTraitFileDependencies()] as $dependency) {
			$dependencyFiles[$dependency] = true;
		}

		$dependencyFiles = array_keys($dependencyFiles);
		sort($dependencyFiles, SORT_STRING);
		foreach ($dependencyFiles as $dependency) {
			$files[$dependency] ??= self::hash($dependency);
		}

		$values = [];
		foreach ($valueDependencies['values'] as $id => $value) {
			$values[$id] = [$value[0], $value[1], $value[2]];
		}

		ksort($values, SORT_STRING);

		$types = [];
		foreach ($collected as $key => $list) {
			$parts = self::splitKey($key);
			$types[self::key($parts[0], $parts[1] - $topStart, $parts[2] - $topStart)] = self::describe(
				TypeCombinator::union(...$list),
				$this->typeStringResolver,
			);
		}

		ksort($types, SORT_STRING);

		return ['start' => $topStart, 'types' => $types, 'files' => $files, 'values' => array_values($values)];
	}

	// A trait method is analysed under the name and visibility the using class's adaptations give it, as PHPStan's
	// TraitUseHandler does: the last alias of the method in a `use` of the trait names it.
	private function asUsed(ClassMethod $method, string $traitName, string $usingClass): ClassMethod
	{
		$file = $this->reflectionProvider->getClass($usingClass)->getFileName();
		if ($file === null) {
			return $method;
		}

		$lower = strtolower($method->name->toString());
		$newName = null;
		$newModifier = null;
		foreach ((new NodeFinder())->findInstanceOf($this->parser->parseFile($file), ClassLike::class) as $classLike) {
			if (DeclaredNames::ofClass($classLike) !== $usingClass) {
				continue;
			}

			foreach ($classLike->getTraitUses() as $traitUse) {
				$usesTrait = false;
				foreach ($traitUse->traits as $trait) {
					$usesTrait = $usesTrait || $trait->toString() === $traitName;
				}

				if (!$usesTrait) {
					continue;
				}

				foreach ($traitUse->adaptations as $adaptation) {
					if (
						!$adaptation instanceof Stmt\TraitUseAdaptation\Alias
						|| strtolower($adaptation->method->toString()) !== $lower
						|| ($adaptation->trait !== null && $adaptation->trait->toString() !== $traitName)
					) {
						continue;
					}

					$newModifier = $adaptation->newModifier ?? $newModifier;
					$newName = $adaptation->newName ?? $newName;
				}
			}
		}

		if ($newName === null && $newModifier === null) {
			return $method;
		}

		$used = clone $method;
		if ($newModifier !== null) {
			$used->flags = $used->flags & ~Modifiers::VISIBILITY_MASK | $newModifier;
		}

		if ($newName !== null) {
			$used->setAttribute('originalTraitMethodName', $lower);
			$used->name = $newName;
		}

		return $used;
	}

	/**
	 * @return array{string, int, int}
	 */
	private static function splitKey(string $key): array
	{
		$at = (int) strrpos($key, '@');
		$dash = (int) strrpos($key, '-');

		return [substr($key, 0, $at), (int) substr($key, $at + 1, $dash - $at - 1), (int) substr($key, $dash + 1)];
	}

	// Every expression a template value can be read off: an assigned value, an array item, an argument.

	/**
	 * @param array<Node> $nodes
	 * @return array<string, true>
	 */
	private static function wanted(array $nodes): array
	{
		$wanted = [];
		foreach ((new NodeFinder())->find($nodes, static fn (Node $node): bool => $node instanceof Expr\Assign
			|| $node instanceof Expr\AssignOp
			|| $node instanceof Expr\AssignRef
			|| $node instanceof Node\ArrayItem
			|| $node instanceof Node\Arg
			|| (
				($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
				&& $node->var instanceof Expr\Variable
				&& $node->var->name !== 'this'
			)) as $holder) {
			if ($holder instanceof Expr\MethodCall || $holder instanceof Expr\NullsafeMethodCall) {
				$value = $holder->var;
			} elseif ($holder instanceof Node\ArrayItem || $holder instanceof Node\Arg) {
				$value = $holder->value;
			} elseif (
				$holder instanceof Expr\Assign
				|| $holder instanceof Expr\AssignOp
				|| $holder instanceof Expr\AssignRef
			) {
				$value = $holder->expr;
			} else {
				continue;
			}

			$start = $value->getAttribute('startFilePos');
			$end = $value->getAttribute('endFilePos');
			if (is_int($start) && is_int($end)) {
				$wanted[get_class($value) . '@' . $start . '-' . $end] = true;
			}
		}

		return $wanted;
	}

	// ValueDependencyCollector records into the file the analysis has started, or into a rule on collected data. A
	// body typed while another file is analysed records into a file of its own, and the other file's record goes on.

	/**
	 * @return array<string, mixed>
	 */
	private function detachCollector(): array
	{
		return (function (): array {
			$saved = [
				'analysedFile' => $this->analysedFile,
				'values' => $this->values,
				'dependents' => $this->dependents,
				'dependedOnClasses' => $this->dependedOnClasses,
				'collectedDataRuleValues' => $this->collectedDataRuleValues,
			];
			$this->collectedDataRuleValues = null;

			return $saved;
		})->call($this->valueDependencyCollector);
	}

	/**
	 * @param array<string, mixed> $saved
	 */
	private function restoreCollector(array $saved): void
	{
		(function () use ($saved): void {
			$this->analysedFile = $saved['analysedFile'];
			$this->values = $saved['values'];
			$this->dependents = $saved['dependents'];
			$this->dependedOnClasses = $saved['dependedOnClasses'];
			$this->collectedDataRuleValues = $saved['collectedDataRuleValues'];
		})->call($this->valueDependencyCollector);
	}

}
