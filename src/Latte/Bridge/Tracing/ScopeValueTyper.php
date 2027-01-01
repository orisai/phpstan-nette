<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Closure as PhpClosure;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Support\ChosenValues;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Nette\Support\HandedType;
use OriPhpstan\Nette\Support\HandedUnion;
use OriPhpstan\Nette\Support\HandedValues;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\OutsideStratum;
use OriPhpstan\Nette\Support\QuestionCycles;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\ScopeStage;
use OriPhpstan\Trace\Facts\ScopeWalks;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Support\AbsentSymbols;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use OriPhpstan\Trace\Support\DeclarationReads;
use OriPhpstan\Trace\Support\FileRecords;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use OriPhpstan\Trace\Support\QuestionConditions;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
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
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function assert;
use function count;
use function file_get_contents;
use function get_class;
use function is_array;
use function is_int;
use function is_string;
use function ksort;
use function preg_replace;
use function serialize;
use function sha1;
use function strpos;
use function strrpos;
use function substr;
use function usort;
use const SORT_STRING;

/**
 * The type of a value PHP code assigns to a template, as PHPStan's scope gives it at the expression: one scope pass per
 * body, entered for the class declaring it, kept as descriptions while what the pass depends on stays the same.
 */
final class ScopeValueTyper implements ExpressionTypes
{

	private const FORMAT_VERSION = 14;

	private const NODE_PREFIX = 'scope-values|';

	private const MAX_WRITTEN = 60;

	/** Before the kept description of a type holding a mixed no declaration states. */
	private const UNSTATED = '?';

	private const SCRIPT = 'script';

	private const METHOD = 'method';

	private const FUNCTION = 'function';

	private ScopeWalks $walks;

	private ScopePass $pass;

	private ValueDependencyCollector $valueDependencyCollector;

	private Parser $parser;

	private TypeStringResolver $typeStringResolver;

	private PhpstanConfigSalt $salt;

	private ValueDependencyLog $valueDependencies;

	private ?LatteAnalysisCache $cache;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	private FileRecords $fileRecords;

	/** @var array<string, array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>, consulted?: list<string>}> */
	private array $bodies = [];

	/** @var array<string, list<array{conditions: QuestionConditions, consulted: array<string, bool>, variant: array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>}, cut: list<string>, taint: list<string>, asked: array<string, true>, resolving: list<string>}>> */
	private array $contextual = [];

	/** @var array<string, list<array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}>> */
	private array $places = [];

	private OpenQuestions $questions;

	private OpenResolutions $resolutions;

	/** @var array<string, Type|null> the types the spelled descriptions read back as */
	private array $readBack = [];

	/** @var array<string, Type> */
	private array $parsed = [];

	private ?Container $container;

	private ?AbsentSymbols $absentSymbols;

	private ?DeclarationReads $declarationReads;

	/** @var list<HandedValues>|null */
	private ?array $handed = null;

	/** @var (PhpClosure(string): bool)|null */
	private ?PhpClosure $isFirstParty = null;

	public function __construct(
		ScopeWalks $walks,
		ScopePass $pass,
		ValueDependencyCollector $valueDependencyCollector,
		Parser $parser,
		TypeStringResolver $typeStringResolver,
		PhpstanConfigSalt $salt,
		ValueDependencyLog $valueDependencies,
		FileRecords $fileRecords,
		?LatteAnalysisCache $cache = null,
		?BootstrapFilesLoader $bootstrapFilesLoader = null,
		?OpenQuestions $questions = null,
		?Container $container = null,
		?AbsentSymbols $absentSymbols = null,
		?DeclarationReads $declarationReads = null,
		?OpenResolutions $resolutions = null
	)
	{
		$this->resolutions = $resolutions ?? new OpenResolutions();
		$this->declarationReads = $declarationReads;
		$this->absentSymbols = $absentSymbols;
		$this->container = $container;
		$this->questions = $questions ?? new OpenQuestions();
		$this->fileRecords = $fileRecords;
		$this->walks = $walks;
		$this->pass = $pass;
		$this->valueDependencyCollector = $valueDependencyCollector;
		$this->parser = $parser;
		$this->typeStringResolver = $typeStringResolver;
		$this->salt = $salt;
		$this->valueDependencies = $valueDependencies;
		$this->cache = $cache;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
	}

	/**
	 * The typer of a trace whose read set holds first-party files only: a vendor declaration changes with the installed
	 * packages, which the configuration's salt holds.
	 *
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

		foreach ($body['files'] as $file) {
			if ($this->isFirstParty === null || ($this->isFirstParty)($file)) {
				$readSet[] = $file;
			}
		}

		$this->valueDependencies->record($body['values']);

		$description = $body['types'][self::key(get_class($expr), $start - $body['start'], $end - $body['start'])]
			?? self::UNSTATED . 'mixed';

		return $this->parsed[$description] ??= self::stated($description, $this->typeStringResolver);
	}

	/**
	 * The type of a description of describeStated().
	 */
	public static function stated(string $description, TypeStringResolver $resolver): Type
	{
		$unstated = strpos($description, self::UNSTATED) === 0;
		try {
			$type = $resolver->resolve($unstated ? substr($description, 1) : $description);
		} catch (Throwable $e) { // @codeCoverageIgnore PHPStan's type parser failing on a description it wrote
			return new MixedType(); // @codeCoverageIgnore
		} // @codeCoverageIgnore

		return !$unstated ? $type : TypeTraverser::map(
			$type,
			static fn (Type $type, callable $traverse): Type => $type instanceof MixedType
				? new MixedType()
				: $traverse($type),
		);
	}

	/**
	 * Whether the type is mixed, or holds one, where no declaration states it or the description could not spell the type:
	 * nothing says what the value is there.
	 */
	public static function isUnstated(Type $type): bool
	{
		$unstated = false;
		TypeTraverser::map($type, static function (Type $type, callable $traverse) use (&$unstated): Type {
			$unstated = $unstated
				|| $type instanceof ErrorType
				|| ($type instanceof MixedType && !$type instanceof TemplateType && !$type->isExplicitMixed());

			return $traverse($type);
		});

		return $unstated;
	}

	/**
	 * The type as a PHPDoc type of the template's global namespace, PHPStan's precise description with the exact literal
	 * types; what the template's PHPDoc cannot spell back is mixed, an array of unknown items `array<mixed>`.
	 */
	public static function describe(Type $type, ?TypeStringResolver $readBack = null): string
	{
		if ($type instanceof NeverType) {
			return 'mixed';
		}

		$plain = self::plain($type);
		if ($readBack !== null) {
			return self::descriptionReadBack($plain, $readBack) ?? 'mixed';
		}

		$description = $plain->describe(VerbosityLevel::precise());

		return self::isSpelled($description) ? $description : 'mixed';
	}

	/**
	 * The description of the type the template's global namespace reads back, null where it reads none.
	 */
	public static function descriptionReadBack(Type $type, TypeStringResolver $resolver): ?string
	{
		$description = $type->describe(VerbosityLevel::precise());
		if (self::isSpelled($description) && self::readsBack($description, $type, $resolver)) {
			return $description;
		}

		$written = (string) $type->toPhpDocNode();

		return $written !== $description
			&& self::isSpelled($written)
			&& self::readsBack($written, $type, $resolver)
				? $written
				: null;
	}

	private static function isSpelled(string $description): bool
	{
		return strpos($description, '*') === false
			&& strpos($description, '@') === false
			&& PhpDocTypeQualifier::parse($description) !== null;
	}

	private static function plain(Type $type): Type
	{
		return TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if ($type instanceof HandedType) {
				return $type->spelled();
			}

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
	}

	/**
	 * PHPStan's precise description, a value's type that knows more than its class written as the type read back.
	 */
	public static function spell(Type $type): string
	{
		return TypeTraverser::map(
			$type,
			static fn (Type $type, callable $traverse): Type => $type instanceof HandedType
				? $type->spelled()
				: $traverse($type),
		)->describe(VerbosityLevel::precise());
	}

	/**
	 * Whether a description reads back as a supertype of the type it describes: a name in it may be a type alias of the
	 * class it came from, which the template's global namespace reads as a class.
	 */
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
		if ($type instanceof NeverType) {
			return 'mixed';
		}

		$plain = self::plain($type);
		$description = $plain->describe(VerbosityLevel::precise());
		if ($this->isReadBack($description, $plain)) {
			return $description;
		}

		// Inside itself a named recursive alias is described by its name, which only its class knows.
		$written = (string) $plain->toPhpDocNode();

		return $written !== $description && $this->isReadBack($written, $plain) ? $written : 'mixed';
	}

	private function isReadBack(string $description, Type $type): bool
	{
		if (!array_key_exists($description, $this->readBack)) {
			$this->readBack[$description] = $this->readBack($description);
		}

		$read = $this->readBack[$description];

		return $read !== null && $read->isSuperTypeOf($type)->yes();
	}

	private function readBack(string $description): ?Type
	{
		if (!self::isSpelled($description)) {
			return null;
		}

		try {
			return $this->typeStringResolver->resolve($description);
		} catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * The description, marked where a mixed in it stands for a type nothing states or the description cannot spell.
	 */
	public function describeStated(Type $type): string
	{
		$description = $this->describeReadable($type);

		return (strpos($description, 'mixed') !== false && self::isLostIn($type, $description) ? self::UNSTATED : '')
			. $description;
	}

	private static function key(string $class, int $start, int $end): string
	{
		return $class . '@' . $start . '-' . $end;
	}

	/**
	 * @return array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>, consulted?: list<string>}|null
	 */
	private function body(string $file, int $start, int $end, Frame $frame): ?array
	{
		return $this->questions->settling(fn (): array => $this->bodyOnce($file, $start, $end, $frame));
	}

	/**
	 * @return array{array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>, consulted?: list<string>}|null, bool}
	 */
	private function bodyOnce(string $file, int $start, int $end, Frame $frame): array
	{
		$ast = null;
		$places = $this->places[$file] ?? null;
		if ($places === null) {
			try {
				$ast = $this->parser->parseFile($file);
			} catch (Throwable $e) { // @codeCoverageIgnore a file the core already parsed failing to parse
				return [null, false]; // @codeCoverageIgnore a file the core already parsed failing to parse
			}

			$places = $this->places[$file] = self::places($ast);
		}

		$place = self::placeAt($places, $start, $end);
		if ($place !== null && $place['kind'] === self::METHOD && $place['class'] === null) {
			return [null, false];
		}

		[$kind, $scopeClass, $inTrait, $topStart] = $place === null
			? [self::SCRIPT, null, false, 0]
			: [$place['kind'], $place['class'], $place['trait'], $place['start']];
		$usingClass = null;
		if ($inTrait) {
			$usingClass = $frame->isFree() || $frame->getLexicalClass()->isTrait()
				? ($frame->isFree() ? null : $frame->getEntryClass()->getName())
				: $frame->getLexicalClass()->getName();
			if ($usingClass === null) {
				return [null, false];
			}
		}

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

		$taken = $this->takeKept($memoKey);
		if ($taken !== null) {
			return [$taken, false];
		}

		$source = file_get_contents($file);
		if ($source === false) {
			return [null, false]; // @codeCoverageIgnore an IO failure after the file was parsed
		}

		$bodyText = $place === null
			? $source
			: substr($source, $topStart, $place['end'] - $topStart + 1);
		$cacheKey = sha1(serialize([
			self::FORMAT_VERSION,
			$this->salt->get(),
			$file,
			$kind,
			$scopeClass,
			$usingClass,
			$bodyText,
		]));
		$context = self::context($source, $places, $place);

		$stored = $this->cache === null
			? null
			: $this->cache->readContentAddressed(
				$cacheKey,
				self::NODE_PREFIX . $file,
			);
		if ($stored !== null && $this->isFresh($stored, $context) && $this->answersHere($stored['consulted'] ?? [])) {
			/** @var array<string, string> $types */
			$types = $stored['types'];
			/** @var list<string> $files */
			$files = array_keys($stored['files']);
			/** @var list<array{string, string, string}> $values */
			$values = $stored['values'];
			/** @var list<string> $consulted */
			$consulted = $stored['consulted'];

			return [$this->bodies[$memoKey] = ['start' => $topStart, 'types' => $types, 'files' => $files, 'values' => $values, 'consulted' => $consulted], false];
		}

		$ast ??= $this->parser->parseFile($file);
		[$classLike, $top] = $place === null ? [null, null] : self::nodesAt($ast, $topStart);
		$this->questions->enter("pass\0" . $memoKey, false);
		$this->questions->computing('scope pass');
		try {
			[[$computed, $stage], $asked] = $this->resolutions->during(
				fn (): array => $this->compute($file, $ast, $classLike, $top, $usingClass, $topStart),
			);
		} catch (Throwable $e) { // @codeCoverageIgnore only a configured bootstrap file failing throws here
			$this->questions->leave(); // @codeCoverageIgnore only a configured bootstrap file failing throws here

			throw $e; // @codeCoverageIgnore only a configured bootstrap file failing throws here
		}

		[$settled, $consulted] = OutsideStratum::leave($this->questions);
		$cut = $this->questions->lastCut();
		$taint = $this->questions->lastTaint();
		$conditions = $this->questions->lastConditions();

		$resolving = $this->resolutions->among($asked);
		if ($computed !== null && ($resolving !== [] || !$this->questions->lastStorable())) {
			if ($conditions !== null) {
				$this->contextual[$memoKey][] = [
					'conditions' => $conditions,
					'consulted' => $consulted,
					'variant' => $computed,
					'cut' => $cut,
					'taint' => $taint,
					'asked' => $asked,
					'resolving' => $resolving,
				];
			}

			return [$computed, !$settled];
		}

		if ($stage !== null) {
			$stage->keep();
		}

		if ($computed === null) {
			return [$this->bodies[$memoKey] = ['start' => $topStart, 'types' => [], 'files' => [$file], 'values' => []], false];
		}

		$closed = array_keys(QuestionCycles::closed($this->questions, $consulted));
		if ($this->cache !== null) {
			$this->cache->writeContentAddressed($cacheKey, self::NODE_PREFIX . $file, [
				'formatVersion' => self::FORMAT_VERSION,
				'context' => $context,
				'types' => $computed['types'],
				'files' => $this->recordsOf($file, $computed['files']),
				'values' => $computed['values'],
				'consulted' => $closed,
			]);
		}

		return [$this->bodies[$memoKey] = $computed + ['consulted' => $closed], false];
	}

	/**
	 * A kept pass that is the one walked here: what decided its cuts is the same, and the places it asked for are being
	 * resolved as they were.
	 *
	 * @return array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>}|null
	 */
	private function takeKept(string $memoKey): ?array
	{
		foreach ($this->contextual[$memoKey] ?? [] as $kept) {
			if (
				!$this->questions->holds($kept['conditions'])
				|| $this->resolutions->among($kept['asked']) !== $kept['resolving']
			) {
				continue;
			}

			$this->questions->assume($kept['conditions']);
			foreach ($kept['consulted'] as $question => $_) {
				$this->questions->ask($question);
			}

			$this->questions->reuse($kept['cut']);
			$this->questions->taint($kept['taint']);
			$this->resolutions->take($kept['asked']);

			return $kept['variant'];
		}

		return null;
	}

	/**
	 * Whether a pass is valid here: where none of the questions it consulted is cut, as it would answer otherwise.
	 *
	 * @param array<mixed> $consulted
	 */
	private function answersHere(array $consulted): bool
	{
		$uncut = [];
		foreach ($consulted as $key) {
			if (!is_string($key)) {
				return false;
			}

			$uncut[$key] = false;
		}

		return $this->questions->areCutAs($uncut);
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

		foreach ($stored['files'] as $file => $record) {
			if (!is_string($file) || !$this->fileRecords->isCurrent($file, $record)) {
				return false;
			}
		}

		return $this->valueDependencies->isCurrent($stored['values'] ?? null);
	}

	/**
	 * The records a kept pass is compared by: PHPStan only reflected the files besides the body's own, what an
	 * extension read of their bodies is in the values.
	 *
	 * @param list<string> $dependencies
	 * @return array<string, string>
	 */
	private function recordsOf(string $file, array $dependencies): array
	{
		$records = [$file => $this->fileRecords->ofContent($file)];
		foreach ($dependencies as $dependency) {
			$records[$dependency] ??= $this->fileRecords->ofDeclarations($dependency);
		}

		return $records;
	}

	/**
	 * The file without the bodies of its other methods and functions but a constructor's: the body's types read its
	 * declarations, and a private property without a type is inferred from the constructor.
	 *
	 * @param list<array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}> $places
	 * @param array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}|null $place
	 */
	private static function context(string $source, array $places, ?array $place): string
	{
		if ($place === null) {
			return sha1($source);
		}

		$ranges = [];
		foreach ($places as $other) {
			if ($other['body'] !== null && $other['start'] !== $place['start']) {
				$ranges[] = $other['body'];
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
	 * The methods and functions a file declares by their positions, in the order of the source: the class of a method,
	 * whether it is a trait, and the statements of a body a constructor does not have.
	 *
	 * @param array<Node> $ast
	 * @return list<array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}>
	 */
	private static function places(array $ast): array
	{
		$places = [];
		foreach ((new NodeFinder())->find(
			$ast,
			static fn (Node $node): bool => $node instanceof ClassLike || $node instanceof Function_,
		) as $holder) {
			if ($holder instanceof Function_) {
				$places[] = self::place(self::FUNCTION, $holder, null, false, false);

				continue;
			}

			assert($holder instanceof ClassLike);
			$class = DeclaredNames::ofClass($holder);
			foreach ($holder->getMethods() as $method) {
				$places[] = self::place(
					self::METHOD,
					$method,
					$class,
					$holder instanceof Stmt\Trait_,
					$method->name->toLowerString() === '__construct',
				);
			}
		}

		return $places;
	}

	/**
	 * @param ClassMethod|Function_ $node
	 * @return array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}
	 */
	private static function place(string $kind, Node $node, ?string $class, bool $trait, bool $constructor): array
	{
		$stmts = $node->stmts ?? [];

		return [
			'kind' => $kind,
			'class' => $class,
			'trait' => $trait,
			'start' => $node->getStartFilePos(),
			'end' => $node->getEndFilePos(),
			'body' => $constructor || $stmts === []
				? null
				: [$stmts[0]->getStartFilePos(), $stmts[count($stmts) - 1]->getEndFilePos()],
		];
	}

	/**
	 * The innermost method holding the position, else the innermost function; null in the top level of a script.
	 *
	 * @param list<array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}> $places
	 * @return array{kind: string, class: string|null, trait: bool, start: int, end: int, body: array{int, int}|null}|null
	 */
	private static function placeAt(array $places, int $start, int $end): ?array
	{
		$found = null;
		foreach ($places as $place) {
			if (
				$place['start'] <= $start
				&& $place['end'] >= $end
				&& (
					$found === null
					|| ($place['kind'] === $found['kind'] ? $place['start'] > $found['start'] : $place['kind'] === self::METHOD)
				)
			) {
				$found = $place;
			}
		}

		return $found;
	}

	/**
	 * The method or function starting at the position, with the class declaring the method.
	 *
	 * @param array<Stmt> $ast
	 * @return array{ClassLike|null, ClassMethod|Function_|null}
	 */
	private static function nodesAt(array $ast, int $start): array
	{
		foreach (VariableEffects::ofStatements($ast)->declarationsAt($start, $start) as $declaration) {
			$node = $declaration->getNode();
			if (($node instanceof ClassMethod || $node instanceof Function_) && $node->getStartFilePos() === $start) {
				return [$declaration->getClass(), $node];
			}
		}

		return [null, null]; // @codeCoverageIgnore the places are those of the same file
	}

	/**
	 * The core's scope walk of the body, run once: it types the wanted expressions and feeds the body's scope tier,
	 * staged until the caller keeps it (a pass cut by an open question keeps nothing).
	 *
	 * @param array<Node\Stmt> $ast
	 * @param ClassMethod|Function_|null $top
	 * @return array{array{start: int, types: array<string, string>, files: list<string>, values: list<array{string, string, string}>}|null, ScopeStage|null}
	 */
	private function compute(
		string $file,
		array $ast,
		?ClassLike $classLike,
		?Node $top,
		?string $usingClass,
		int $topStart
	): array
	{
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		$wanted = self::wanted($top === null ? $ast : [$top]);
		$collected = [];
		$callback = function (Node $node, Scope $scope) use (&$collected, $wanted): void {
			if (!$node instanceof Expr) {
				return;
			}

			$start = $node->getAttribute('startFilePos');
			$end = $node->getAttribute('endFilePos');
			if (!is_int($start) || !is_int($end)) {
				return; // @codeCoverageIgnore a synthetic node of PHPStan without file positions
			}

			$key = get_class($node) . '@' . $start . '-' . $end;
			if (isset($wanted[$key])) {
				assert($scope instanceof DependencyTracker);
				$collected[$key][] = $this->valueType($node, $scope);
			}
		};

		$saved = $this->detachCollector();
		$this->valueDependencyCollector->startFile($file);
		try {
			if ($top === null) {
				$walk = $this->walks->ofFile($file, $ast);
				$stage = $this->pass->stage(VariableEffects::ofStatements($ast), $walk, null, $callback);
			} else {
				$walk = $this->walks->ofBody($file, $top, $classLike, $usingClass);
				$stage = $this->pass->stage(VariableEffects::of($top), $walk, $usingClass, $callback);
			}

			$dependencies = $stage !== null ? $stage->dependencies() : null;

			if ($dependencies === null) {
				$this->valueDependencyCollector->finishFile();
				$this->restoreCollector($saved);

				return [null, null];
			}

			foreach ($walk->dependedOnClasses() as $classReflection) {
				$this->valueDependencyCollector->noteClassDependency($classReflection);
			}
		} catch (Throwable $e) {
			$this->valueDependencyCollector->finishFile();
			$this->restoreCollector($saved);

			return [null, null];
		}

		$valueDependencies = $this->valueDependencyCollector->finishFile();
		$this->restoreCollector(self::withDeclarationsOf($saved, $valueDependencies));

		$dependencies = array_keys([$file => true] + array_fill_keys($dependencies, true));

		$values = [];
		foreach ($valueDependencies['values'] as $id => $value) {
			$values[$id] = [$value[0], $value[1], $value[2]];
		}

		if ($this->declarationReads !== null) {
			$dependencies = array_values(array_unique([
				...$dependencies,
				...$this->declarationReads->filesOf($dependencies),
			]));
		}

		foreach ($this->absentSymbols === null ? [] : $this->absentSymbols->namedInDeclarationsOf(
			$dependencies,
		) as $absent) {
			$values[ValueDependencyCollector::getId($absent[0], $absent[1])] ??= $absent;
		}

		ksort($values, SORT_STRING);

		$types = [];
		foreach ($collected as $key => $list) {
			$parts = self::splitKey($key);
			$type = TypeCombinator::union(...$list);
			$types[self::key(
				$parts[0],
				$parts[1] - $topStart,
				$parts[2] - $topStart,
			)] = $this->describeStated($type);
		}

		ksort($types, SORT_STRING);

		return [['start' => $topStart, 'types' => $types, 'files' => $dependencies, 'values' => array_values(
			$values,
		)], $stage];
	}

	/**
	 * Whether a mixed of the description stands for a type the value has, or for one nothing states.
	 */
	private static function isLostIn(Type $type, string $description): bool
	{
		$lost = $description === 'mixed' && !$type instanceof MixedType;
		TypeTraverser::map($type, static function (Type $type, callable $traverse) use (&$lost): Type {
			$lost = $lost
				|| $type instanceof CallableType
				|| ($type instanceof ObjectType && $type->getClassName() === PhpClosure::class);

			return $traverse($type);
		});

		return $lost || self::isUnstated($type);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function valueType(Expr $value, Scope $scope): Type
	{
		$types = [];
		$written = [];
		foreach (ChosenValues::of($value, $scope) as $chosen) {
			$type = $this->handedType($chosen, $scope) ?? $scope->getType($chosen);
			if (!$type instanceof NeverType) {
				$types[] = $type;
				$written[] = $chosen;
			}
		}

		if (!HandedUnion::holdsHanded($types)) {
			return $scope->getType($value);
		}

		foreach ($types as $at => $type) {
			$types[$at] = self::writtenAs($type, $written[$at]);
		}

		$joined = HandedUnion::of($types);

		return $scope->getType($value)->isNull()->no() ? TypeCombinator::removeNull($joined) : $joined;
	}

	/**
	 * The value's type, each handed object it may be with the code it is written as.
	 */
	private static function writtenAs(Type $type, Expr $value): Type
	{
		$types = [];
		foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $one) {
			$types[] = $one instanceof HandedType ? $one->writtenAs(self::written($value)) : $one;
		}

		return HandedUnion::holdsHanded($types) ? HandedUnion::of($types) : $type;
	}

	private static function written(Expr $value): string
	{
		$written = (string) preg_replace('~\s+~', ' ', (new Standard())->prettyPrintExpr($value));

		return (string) preg_replace('~^(.{' . self::MAX_WRITTEN . '}).+~u', '$1...', $written);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function handedType(Expr $value, Scope $scope): ?Type
	{
		if ($this->handed === null) {
			$this->handed = [];
			// Asked for late: what answers may itself be built with this typer.
			foreach ($this->container === null ? [] : $this->container->getServicesByTag(
				HandedValues::TAG,
			) as $service) {
				assert($service instanceof HandedValues);
				$this->handed[] = $service;
			}
		}

		foreach ($this->handed as $values) {
			$type = $values->typeOf($value, $scope);
			if ($type !== null) {
				return $type;
			}
		}

		return null;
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

	/**
	 * Every expression a template value can be read off: an assigned value, an array item, an argument; the array a
	 * foreach iterates and the object a property or a method is read of.
	 *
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
			|| $node instanceof Node\Stmt\Foreach_
			|| (
				($node instanceof Expr\MethodCall
					|| $node instanceof Expr\NullsafeMethodCall
					|| $node instanceof Expr\PropertyFetch
					|| $node instanceof Expr\NullsafePropertyFetch)
				&& $node->var instanceof Expr\Variable
				&& $node->var->name !== 'this'
			)) as $holder) {
			if (
				$holder instanceof Expr\MethodCall
				|| $holder instanceof Expr\NullsafeMethodCall
				|| $holder instanceof Expr\PropertyFetch
				|| $holder instanceof Expr\NullsafePropertyFetch
			) {
				$value = $holder->var;
			} elseif ($holder instanceof Node\ArrayItem || $holder instanceof Node\Arg) {
				$value = $holder->value;
			} elseif ($holder instanceof Node\Stmt\Foreach_) {
				$value = $holder->expr;
			} else {
				assert(
					$holder instanceof Expr\Assign
					|| $holder instanceof Expr\AssignOp
					|| $holder instanceof Expr\AssignRef,
				);
				$value = $holder->expr;
			}

			$start = $value->getAttribute('startFilePos');
			$end = $value->getAttribute('endFilePos');
			if (is_int($start) && is_int($end)) {
				$wanted[get_class($value) . '@' . $start . '-' . $end] = true;
			}
		}

		return $wanted;
	}

	/**
	 * Saves the state of ValueDependencyCollector, so a body typed while another file is analysed records into a file
	 * of its own, and the other file's record goes on.
	 *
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
	 * What the declarations the body made PHPStan resolve did not find: PHPStan resolves them once per process, so the
	 * file analysed around the body is the only one it can record it with.
	 *
	 * @param array<string, mixed> $saved
	 * @param array<string, mixed> $finished
	 * @return array<string, mixed>
	 */
	private static function withDeclarationsOf(array $saved, array $finished): array
	{
		if ($saved['analysedFile'] === null) {
			return $saved;
		}

		foreach ($finished['dependents'] as $file => ['declarations' => $ids]) {
			foreach ($ids as $id) {
				$saved['values'][$id] ??= $finished['values'][$id];
				$saved['dependents'][$file]['analysis'] ??= [];
				$saved['dependents'][$file]['declarations'][$id] = true;
			}
		}

		return $saved;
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
