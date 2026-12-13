<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function assert;
use function file_get_contents;
use function is_array;
use function is_string;
use function preg_match;
use function serialize;
use function sha1;
use function sort;
use function strtolower;
use function usort;

// Every first-party method call by a literal name, as plain facts per file: where it is written and its site, the
// body holding it and its place among the calls of the name there (`Class::method#name#n`, stable while the body's
// calls of the name stay), and every name written where no call is followed - a string (a callable array, a
// call_user_func() argument), a first-class callable. Kept per file under its content hash, so a worker and a warm run
// parse no file.
final class MethodCallIndex
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-method-calls-';

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private Cache $cache;

	private ConfiguredCalls $configured;

	private string $identity;

	/** @var array<string, array{calls: list<array{int, string, string|null}>, names: list<string>}> */
	private array $files = [];

	/** @var array<string, list<string|null>>|null */
	private ?array $byName = null;

	/** @var array<string, true>|null */
	private ?array $named = null;

	/** @var array<string, list<string>|null> */
	private array $sites = [];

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
		?string $codeVersion = null
	)
	{
		$this->paths = $paths;
		$this->fileFinder = $fileFinder;
		$this->parser = $parser;
		$this->cache = $cache;
		$this->configured = $configured;
		$this->identity = self::FORMAT_VERSION . '|' . ($codeVersion ?? LatteCodeVersion::get()) . '|'
			. ($phpVersion === null ? '' : $phpVersion->getVersionId());
	}

	public function prime(string $file): void
	{
		$this->factsOf($file);
	}

	// The sites of the calls of methods of the name in the analysed files, sorted; null when the name is also written
	// where no call is followed, a DI configuration may call it, or a call of it stands outside a named function or a
	// method of a named class.

	/**
	 * @return list<string>|null
	 */
	public function sitesOf(string $name): ?array
	{
		$name = strtolower($name);
		if (array_key_exists($name, $this->sites)) {
			return $this->sites[$name];
		}

		$this->load();
		if (isset($this->named[$name]) || isset($this->configured->methodNames()[$name])) {
			return $this->sites[$name] = null;
		}

		$sites = [];
		foreach ($this->byName[$name] ?? [] as $site) {
			if ($site === null) {
				return $this->sites[$name] = null;
			}

			$sites[] = $site;
		}

		$sites = array_values(array_unique($sites));
		sort($sites);

		return $this->sites[$name] = $sites;
	}

	public function valueOf(string $name): string
	{
		return sha1(serialize($this->sitesOf($name)));
	}

	// The site of the call ending at the position of the file (a call holding another starts where it does), null where
	// none is indexed.
	public function siteAt(string $file, int $position): ?string
	{
		foreach ($this->factsOf($file)['calls'] as [$at, , $site]) {
			if ($at === $position) {
				return $site;
			}
		}

		return null;
	}

	private function load(): void
	{
		if ($this->byName !== null && $this->named !== null) {
			return;
		}

		$byName = [];
		$named = [];
		$files = $this->fileFinder->findFiles($this->paths)->getFiles();
		sort($files);
		foreach ($files as $file) {
			$facts = $this->factsOf($file);
			foreach ($facts['calls'] as [, $name, $site]) {
				$byName[$name][] = $site;
			}

			foreach ($facts['names'] as $name) {
				$named[$name] = true;
			}
		}

		$this->byName = $byName;
		$this->named = $named;
	}

	/**
	 * @return array{calls: list<array{int, string, string|null}>, names: list<string>}
	 */
	private function factsOf(string $file): array
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$code = @file_get_contents($file);
		if (!is_string($code)) {
			return $this->files[$file] = ['calls' => [], 'names' => []];
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity . '|' . sha1($code);
		$stored = $this->cache->load($key, $variableKey);
		if (!is_array($stored)) {
			$stored = $this->extract($file);
			$this->cache->save($key, $variableKey, $stored);
		}

		/** @var array{calls: list<array{int, string, string|null}>, names: list<string>} $stored */
		return $this->files[$file] = $stored;
	}

	/**
	 * @return array{calls: list<array{int, string, string|null}>, names: list<string>}
	 */
	private function extract(string $file): array
	{
		try {
			$ast = $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return ['calls' => [], 'names' => []];
		}

		$finder = new NodeFinder();
		$sites = [];
		foreach ($finder->findInstanceOf($ast, ClassLike::class) as $class) {
			$className = DeclaredNames::ofClass($class);
			if ($className === null) {
				continue;
			}

			foreach ($class->getMethods() as $method) {
				self::bodySites(
					$finder,
					$method->stmts ?? [],
					$className . '::' . strtolower($method->name->toString()),
					$sites,
				);
			}
		}

		foreach ($finder->findInstanceOf($ast, Function_::class) as $function) {
			self::bodySites(
				$finder,
				$function->stmts,
				'function:' . strtolower(DeclaredNames::ofFunction($function)),
				$sites,
			);
		}

		$calls = [];
		$names = [];
		foreach ($finder->find($ast, static fn (Node $node): bool => self::isNamedCall($node)) as $call) {
			assert($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall);
			assert($call->name instanceof Identifier);
			$name = strtolower($call->name->toString());
			if ($call->isFirstClassCallable()) {
				$names[$name] = true;

				continue;
			}

			$position = $call->getEndFilePos();
			$calls[] = [$position, $name, $sites[$position] ?? null];
		}

		foreach ($finder->findInstanceOf($ast, String_::class) as $string) {
			if (preg_match(
				'~^(?:[\\\\A-Za-z_][\\\\A-Za-z0-9_]*::)?([A-Za-z_][A-Za-z0-9_]*)$~',
				$string->value,
				$match,
			) === 1) {
				$names[strtolower($match[1])] = true;
			}
		}

		usort($calls, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
		$names = array_keys($names);
		sort($names);

		return ['calls' => $calls, 'names' => $names];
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

	private static function isNamedCall(Node $node): bool
	{
		return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			&& $node->name instanceof Identifier;
	}

}
