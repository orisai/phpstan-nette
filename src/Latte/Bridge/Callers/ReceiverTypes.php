<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use Closure as PhpClosure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Cache\Cache;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function is_array;
use function sha1;
use function sort;

/**
 * The receivers of the calls the code alone does not type, as PHPStan's scope types them (PHPDoc included).
 *
 * @phpstan-type Entry array{Receivers, array<string, string>}
 * @phpstan-import-type Receivers from MethodCallIndex
 */
final class ReceiverTypes
{

	private const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-method-receivers-';

	private ScopeValueTyper $typer;

	private Parser $parser;

	private Cache $cache;

	private ReflectionProvider $reflectionProvider;

	private FirstPartyPaths $firstPartyPaths;

	/** @var array<string, array<int, Entry>> */
	private array $files = [];

	private FileHashes $fileHashes;

	private PhpstanConfigSalt $configSalt;

	private OpenQuestions $questions;

	private ?string $identity = null;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		ScopeValueTyper $typer,
		Parser $parser,
		Cache $cache,
		ReflectionProvider $reflectionProvider,
		array $firstPartyPaths,
		FileHashes $fileHashes,
		PhpstanConfigSalt $configSalt,
		OpenQuestions $questions
	)
	{
		$this->fileHashes = $fileHashes;
		$this->configSalt = $configSalt;
		$this->questions = $questions;
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->typer = $typer->forBoundary(PhpClosure::fromCallable([$this->firstPartyPaths, 'contains']));
		$this->parser = $parser;
		$this->cache = $cache;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param list<string> $files the first-party files the answer reads, appended
	 * @return Receivers
	 */
	public function of(string $file, int $position, array &$files): ?array
	{
		[$receivers, $read] = $this->questions->settling(fn (): array => $this->entryOnce($file, $position));
		foreach (array_keys($read) as $readFile) {
			$files[] = $readFile;
		}

		return $receivers;
	}

	/**
	 * The entry of a call, stored only when no question was cut beneath its computation.
	 *
	 * @return array{Entry, bool} the entry and whether a question was cut beneath it
	 */
	private function entryOnce(string $file, int $position): array
	{
		$entries = $this->entries($file);
		if (array_key_exists($position, $entries) && $this->isFresh($entries[$position][1])) {
			return [$entries[$position], false];
		}

		$this->questions->enter("receivers\0" . $file . "\0" . $position, false);
		$this->questions->computing('receiver types');
		try {
			$entry = $this->compute($file, $position);
		} finally {
			[$settled] = $this->questions->leave();
		}

		if (!$settled) {
			return [$entry, true];
		}

		if (!$this->questions->lastStorable()) {
			if ($this->questions->isIdle()) {
				$this->files[$file][$position] = $entry;
			}

			return [$entry, false];
		}

		$this->files[$file][$position] = $entry;
		$this->cache->save(self::CACHE_KEY . sha1($file), $this->identity(), $this->files[$file]);

		return [$entry, false];
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION . '|' . LatteCodeVersion::get() . '|'
			. ScopeValueTyper::codeVersion() . '|' . $this->configSalt->get();
	}

	/**
	 * @return array<int, Entry>
	 */
	private function entries(string $file): array
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$stored = $this->cache->load(self::CACHE_KEY . sha1($file), $this->identity());

		/** @var array<int, Entry> $entries */
		$entries = is_array($stored) ? $stored : [];

		return $this->files[$file] = $entries;
	}

	/**
	 * @param array<string, string> $read
	 */
	private function isFresh(array $read): bool
	{
		foreach ($read as $file => $hash) {
			if ($this->fileHashes->of($file) !== $hash) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return Entry
	 */
	private function compute(string $file, int $position): array
	{
		$unread = [null, [$file => $this->fileHashes->of($file)]];
		try {
			$ast = $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) { // @codeCoverageIgnore a file edited after its calls were indexed
			return $unread; // @codeCoverageIgnore a file edited after its calls were indexed
		}

		[$receiver, $frame] = $this->locate($ast, $file, $position);
		if ($receiver === null || $frame === null) {
			return $unread;
		}

		$readSet = [$file];
		$type = $this->typeOf($receiver, $frame, $readSet);
		$read = [];
		foreach (array_unique($readSet) as $readFile) {
			$read[$readFile] = $this->fileHashes->of($readFile);
		}

		return [self::receiversOfType($type), $read];
	}

	/**
	 * A call's result and a property as the reflection of the classes their object may be declares them, PHPDoc
	 * included; any other expression as the scope gives it.
	 *
	 * @param list<string> $readSet
	 */
	private function typeOf(Expr $expr, Frame $frame, array &$readSet): Type
	{
		if (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall || $expr instanceof PropertyFetch)
			&& $expr->name instanceof Identifier
		) {
			$name = $expr->name->toString();
			$types = [];
			foreach ($this->classesOf($this->typeOf($expr->var, $frame, $readSet)) as $class) {
				$this->read($class, $readSet);
				if ($expr instanceof PropertyFetch) {
					if (!$class->hasInstanceProperty($name)) {
						return new MixedType();
					}

					$types[] = $class->getInstanceProperty($name, new OutOfClassScope())->getReadableType();

					continue;
				}

				if (!$class->hasMethod($name)) {
					return new MixedType();
				}

				$method = $class->getMethod($name, new OutOfClassScope());
				$this->read($method->getDeclaringClass(), $readSet);
				$types[] = ParametersAcceptorSelector::combineAcceptors($method->getVariants())->getReturnType();
			}

			return $types === [] ? new MixedType() : TypeCombinator::union(...$types);
		}

		if ($expr instanceof Variable) {
			return $this->typer->typeOf($expr, $frame, $readSet);
		}

		return new MixedType();
	}

	/**
	 * @return list<ClassReflection> empty where the type is not of objects of known classes only
	 */
	private function classesOf(Type $type): array
	{
		$classes = [];
		foreach (self::receiversOfType($type) ?? [] as [$className]) {
			if (!$this->reflectionProvider->hasClass($className)) {
				return [];
			}

			$classes[] = $this->reflectionProvider->getClass($className);
		}

		return $classes;
	}

	/**
	 * @param list<string> $readSet
	 */
	private function read(ClassReflection $class, array &$readSet): void
	{
		foreach ([$class, ...$class->getParents(), ...array_values($class->getInterfaces())] as $declaring) {
			$file = $declaring->getFileName();
			if ($file !== null && $this->firstPartyPaths->contains($file)) {
				$readSet[] = $file;
			}
		}
	}

	/**
	 * @param array<Node> $ast
	 * @return array{Expr|null, Frame|null}
	 */
	private function locate(array $ast, string $file, int $position): array
	{
		$finder = new NodeFinder();
		$call = $finder->findFirst(
			$ast,
			static fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
				&& $node->getEndFilePos() === $position,
		);
		$receiver = $call instanceof MethodCall || $call instanceof NullsafeMethodCall
			? $call->var
			: ($call instanceof StaticCall && $call->class instanceof Expr ? $call->class : null);
		if ($receiver === null) {
			return [null, null]; // @codeCoverageIgnore a file edited after its calls were indexed
		}

		$holds = static fn (Node $body): bool => $body->getStartFilePos() <= $position && $body->getEndFilePos() >= $position;
		foreach ($finder->findInstanceOf($ast, ClassLike::class) as $class) {
			$className = DeclaredNames::ofClass($class);
			if ($className === null || !$holds($class) || !$this->reflectionProvider->hasClass($className)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($className);
			foreach ($class->getMethods() as $method) {
				if ($holds($method)) {
					return [$receiver, self::methodFrame($reflection, $file, $method)];
				}
			}
		}

		foreach ($finder->findInstanceOf($ast, Function_::class) as $function) {
			if ($holds($function)) {
				$free = Composer::freeClass($this->reflectionProvider);
				$name = DeclaredNames::ofFunction($function);

				return [
					$receiver,
					new Frame(
						$free,
						$free,
						$name,
						$file,
						Frame::bodyKey($file, $function),
						$function,
						null,
						null,
						$name . '()',
					),
				];
			}
		}

		return [$receiver, null];
	}

	private static function methodFrame(
		ClassReflection $class,
		string $file,
		ClassMethod $method
	): Frame
	{
		return new Frame(
			$class,
			$class,
			$method->name->toString(),
			$file,
			Frame::bodyKey($file, $method),
			$method,
		);
	}

	/**
	 * @return Receivers the classes an object of the type may be of; null where the type does not say
	 */
	private static function receiversOfType(Type $type): ?array
	{
		$type = TypeCombinator::removeNull($type);
		if ($type instanceof MixedType) {
			return null;
		}

		$receivers = [];
		foreach (TypeUtils::flattenTypes($type) as $member) {
			if ($member->isObject()->no()) {
				continue;
			}

			$classNames = $member->getObjectClassNames();
			if ($classNames === [] || !$member->isObject()->yes()) {
				return null;
			}

			foreach ($classNames as $className) {
				$receivers[$className] = [$className, false];
			}
		}

		$classes = array_keys($receivers);
		sort($classes);
		$sorted = [];
		foreach ($classes as $className) {
			$sorted[] = $receivers[$className];
		}

		return $sorted;
	}

}
