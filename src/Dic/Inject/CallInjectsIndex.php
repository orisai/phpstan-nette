<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\NodeFinder;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_string;
use function sha1;
use function sort;
use function stripos;
use function strtolower;

/**
 * Every first-party call of callInjects() with the classes the object may be of as the syntax tells (`*` for any
 * object), kept per file under its content hash; a file not spelling `callInjects` is not parsed.
 */
final class CallInjectsIndex
{

	public const FORMAT_VERSION = 1;

	public const ANY = '*';

	private const CACHE_KEY = 'orisai-nette-call-injects-';

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private Cache $cache;

	private ?PhpVersion $phpVersion;

	private ?string $identity;

	/** @var list<array{string, int, list<string>}>|null */
	private ?array $facts = null;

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
		$this->phpVersion = $phpVersion;
		$this->identity = $codeVersion === null ? null : $this->identityOf($codeVersion);
	}

	/**
	 * @return list<array{string, int, list<string>}> the file, the line and the classes the object may be of
	 */
	public function facts(): array
	{
		if ($this->facts !== null) {
			return $this->facts;
		}

		$files = $this->replacement->analysedFiles($this->fileFinder->findFiles($this->paths)->getFiles());
		sort($files);
		$facts = [];
		foreach ($files as $file) {
			foreach ($this->factsOf($file) as [$line, $classes]) {
				$facts[] = [$file, $line, $classes];
			}
		}

		return $this->facts = $facts;
	}

	/**
	 * @return list<array{int, list<string>}>
	 */
	private function factsOf(string $file): array
	{
		$code = @file_get_contents($file);
		if (!is_string($code) || stripos($code, 'callinjects') === false) {
			return [];
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity() . '|' . sha1($code);
		/** @var list<array{int, list<string>}>|null $stored */
		$stored = $this->cache->load($key, $variableKey);
		if (!is_array($stored)) {
			$stored = $this->extract($file);
			$this->cache->save($key, $variableKey, $stored);
		}

		return $stored;
	}

	private function identity(): string
	{
		return $this->identity ??= $this->identityOf(sha1(SourceTreeDigest::of(['Dic/Inject' => __DIR__])));
	}

	private function identityOf(string $codeVersion): string
	{
		return self::FORMAT_VERSION . '|' . $codeVersion . '|'
			. ($this->phpVersion === null ? '' : $this->phpVersion->getVersionId());
	}

	/**
	 * @return list<array{int, list<string>}>
	 */
	private function extract(string $file): array
	{
		try {
			$ast = $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return [[0, [self::ANY]]];
		}

		$finder = new NodeFinder();
		$facts = [];
		$functions = $finder->findInstanceOf($ast, FunctionLike::class);
		foreach ($finder->find($ast, static fn (Node $node): bool => self::injected($node) !== null) as $call) {
			$object = self::injected($call);
			if ($object === null) {
				continue; // @codeCoverageIgnore the finder keeps only the calls injected() reads
			}

			$scope = null;
			foreach ($functions as $function) {
				if (
					$function->getStartFilePos() <= $call->getStartFilePos()
					&& $function->getEndFilePos() >= $call->getEndFilePos()
					&& ($scope === null || $function->getStartFilePos() >= $scope->getStartFilePos())
				) {
					$scope = $function;
				}
			}

			$facts[] = [$call->getStartLine(), self::classesOf($object, $scope, $finder)];
		}

		return $facts;
	}

	private static function injected(Node $node): ?Expr
	{
		if (
			($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'callinjects'
		) {
			$argument = $node->getRawArgs()[$node instanceof StaticCall ? 1 : 0] ?? null;

			return $argument instanceof Arg && !$argument->unpack ? $argument->value : null;
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	private static function classesOf(Expr $object, ?FunctionLike $scope, NodeFinder $finder): array
	{
		$class = self::created($object);
		if ($class !== null) {
			return [$class];
		}

		if (!$object instanceof Variable || !is_string($object->name) || $scope === null) {
			return [self::ANY];
		}

		foreach ($scope->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $object->name) {
				$type = $param->type instanceof NullableType ? $param->type->type : $param->type;

				return $type instanceof Name && !$type->isSpecialClassName() ? [$type->toString()] : [self::ANY];
			}
		}

		$classes = [];
		foreach ($finder->findInstanceOf($scope->getStmts() ?? [], Assign::class) as $assign) {
			if (!$assign->var instanceof Variable || $assign->var->name !== $object->name) {
				continue;
			}

			$class = self::created($assign->expr);
			if ($class === null) {
				return [self::ANY];
			}

			if (!in_array($class, $classes, true)) {
				$classes[] = $class;
			}
		}

		return $classes === [] ? [self::ANY] : $classes;
	}

	private static function created(Expr $expr): ?string
	{
		if ($expr instanceof New_) {
			return $expr->class instanceof Name && !$expr->class->isSpecialClassName() ? $expr->class->toString() : null;
		}

		$argument = $expr instanceof MethodCall && $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'createinstance'
			? $expr->getRawArgs()[0] ?? null
			: null;

		return $argument instanceof Arg
			&& $argument->value instanceof ClassConstFetch
			&& $argument->value->class instanceof Name
			&& !$argument->value->class->isSpecialClassName()
			&& $argument->value->name instanceof Identifier
			&& $argument->value->name->toLowerString() === 'class'
				? $argument->value->class->toString()
				: null;
	}

}
