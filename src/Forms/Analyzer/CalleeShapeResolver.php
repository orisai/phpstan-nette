<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Graph\ClosureScope;
use OriPhpstan\Nette\Forms\Support\BoundedMap;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use function array_key_first;
use function array_shift;
use function count;
use function in_array;
use function is_array;
use function is_file;
use function spl_object_id;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;
use function token_get_all;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

/**
 * Resolves, scope-free, the callee behind a call that receives the tracked form as an argument, so
 * the walk can fold in what that callee adds instead of opening the shape.
 */
final class CalleeShapeResolver
{

	private const CLASS_INDEX_CACHE_LIMIT = 64;

	private const BLANK_TOKENS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

	private Parser $richParser;

	private ReflectionProvider $reflectionProvider;

	private FormShapeCache $cache;

	private BoundedMap $classesByFile;

	private ?LocalVariableClassTracker $classTracker = null;

	public function __construct(Parser $richParser, ReflectionProvider $reflectionProvider, FormShapeCache $cache)
	{
		$this->richParser = $richParser;
		$this->reflectionProvider = $reflectionProvider;
		$this->cache = $cache;
		$this->classesByFile = new BoundedMap(self::CLASS_INDEX_CACHE_LIMIT);
	}

	public function recorder(): DependencyRecorder
	{
		return $this->cache->recorder();
	}

	/**
	 * The fully visible body of a method, e.g. one a callable names without calling it (`[$this, 'handler']`).
	 */
	public function methodNodeOf(string $className, string $methodName): ?ClassMethod
	{
		$visible = $this->visibleMethodNodeOf($className, $methodName);

		return $visible === null ? null : $visible[0];
	}

	/**
	 * @return array{ClassMethod, string}|null the method node and the file that declares it
	 */
	public function visibleMethodNodeOf(string $className, string $methodName): ?array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null; // @codeCoverageIgnore the caller names a class reflection gave it
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasNativeMethod($methodName)) {
			return null; // @codeCoverageIgnore the caller names the class declaring the method
		}

		return $this->visibleMethodNode($class->getNativeMethod($methodName));
	}

	/**
	 * The single class every return of the method's own body yields, or null when the returns
	 * disagree, cannot be read, or the last statement is not a return.
	 */
	public function returnedObjectClass(string $className, string $methodName): ?string
	{
		$node = $this->methodNodeOf($className, $methodName);
		if ($node === null) {
			return null;
		}

		$stmts = $node->stmts ?? [];
		$last = $stmts === [] ? null : $stmts[count($stmts) - 1];
		if (!$last instanceof Return_ || $last->expr === null) {
			return null;
		}

		$owner = $this->declaringClassName($className, $methodName);
		$innerIds = ClosureScope::innerNodeIds($stmts);

		$classes = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, Return_::class) as $return) {
			if (isset($innerIds[spl_object_id($return)])) {
				continue;
			}

			$class = $return->expr === null
				? null
				: $this->classTracker()->resolveExpressionClass($return->expr, $node, $owner);
			if ($class === null) {
				return null;
			}

			$classes[$class] = true;
		}

		return count($classes) === 1 ? array_key_first($classes) : null;
	}

	private function declaringClassName(string $className, string $methodName): ?string
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);

		return $class->hasNativeMethod($methodName)
			? $class->getNativeMethod($methodName)->getDeclaringClass()->getName()
			: null;
	}

	private function classTracker(): LocalVariableClassTracker
	{
		return $this->classTracker ??= new LocalVariableClassTracker(
			$this->reflectionProvider,
			$this->cache->recorder(),
		);
	}

	/**
	 * @return array{ClassMethod, string}|null the method node and its file, null when the parsed body is not the whole source body
	 */
	private function visibleMethodNode(ExtendedMethodReflection $method): ?array
	{
		$declaring = $method->getDeclaringClass()->getNativeReflection();
		if (!$declaring->hasMethod($method->getName())) {
			return null; // @codeCoverageIgnore the declaring class has the method natively
		}

		$native = $declaring->getMethod($method->getName());
		$file = $native->getFileName();
		if ($file === false || strncmp($file, 'phar://', 7) === 0 || !is_file($file)) {
			return null;
		}

		$node = $this->methodNode($file, $native);
		if ($node === null || $node->stmts === null || !$this->bodyIsFullyVisible($node, $file)) {
			return null;
		}

		$this->cache->recorder()->record($file);

		return [$node, $file];
	}

	/**
	 * Whether the statements held for this method are the ones its source actually contains, not a
	 * body the parser stripped or rewrote.
	 */
	private function bodyIsFullyVisible(ClassMethod $node, string $file): bool
	{
		foreach ($node->stmts ?? [] as $stmt) {
			if ($stmt->getStartFilePos() < 0) {
				return false;
			}
		}

		return $node->stmts !== [] || $this->sourceBodyIsEmpty($node, $file);
	}

	private function sourceBodyIsEmpty(ClassMethod $node, string $file): bool
	{
		$start = $node->getStartFilePos();
		$end = $node->getEndFilePos();
		if ($start < 0 || $end < $start) {
			return false; // @codeCoverageIgnore the rich parser keeps the positions of a method node
		}

		$source = FileSystem::read($file);
		$depth = 0;
		foreach (token_get_all('<?php ' . substr($source, $start, $end - $start + 1)) as $token) {
			if ($token === '{') {
				$depth++;
			} elseif ($token === '}') {
				$depth--;
			} elseif ($depth > 0 && (!is_array($token) || !in_array($token[0], self::BLANK_TOKENS, true))) {
				return false;
			}
		}

		return true;
	}

	private function methodNode(string $file, ReflectionMethod $native): ?ClassMethod
	{
		$startLine = $native->getStartLine();
		if ($startLine === false) {
			return null; // @codeCoverageIgnore a method of a source file has a start line
		}

		$name = strtolower(self::bodyName($native));
		$owner = strtolower($native->getDeclaringClass()->getName());
		$found = null;
		$candidates = 0;
		foreach ($this->fileClasses($file) as $class) {
			$className = DeclaredNames::ofClass($class);
			foreach ($class->getMethods() as $method) {
				if ($method->getStartLine() !== $startLine || $method->name->toLowerString() !== $name) {
					continue;
				}

				if ($className !== null && strtolower($className) === $owner) {
					return $method;
				}

				if ($className === null || $class instanceof Trait_) {
					$found = $method;
					$candidates++;
				}
			}
		}

		return $candidates === 1 ? $found : null;
	}

	/**
	 * The name the method's body is declared under: a trait's method, not the alias the class takes it as.
	 */
	private static function bodyName(ReflectionMethod $method): string
	{
		$name = $method->getName();
		$queue = [$method->getDeclaringClass()];
		while ($queue !== []) {
			$class = array_shift($queue);
			$original = $class->getTraitAliases()[$name] ?? null;
			if ($original !== null) {
				$separator = strpos($original, '::');
				$name = $separator === false ? $original : substr($original, $separator + 2);
			}

			foreach ($class->getTraits() as $trait) {
				$queue[] = $trait;
			}
		}

		return $name;
	}

	/**
	 * @return list<ClassLike>
	 */
	private function fileClasses(string $file): array
	{
		$this->cache->recorder()->record($file);

		if ($this->classesByFile->has($file)) {
			/** @var list<ClassLike> $cached */
			$cached = $this->classesByFile->get($file);

			return $cached;
		}

		/** @var list<ClassLike> $classes */
		$classes = (new NodeFinder())->find(
			$this->richParser->parseFile($file),
			static fn (Node $n): bool => $n instanceof ClassLike,
		);
		$this->classesByFile->set($file, $classes);

		return $classes;
	}

}
