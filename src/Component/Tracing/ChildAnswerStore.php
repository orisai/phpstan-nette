<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ChildAnswer;
use OriPhpstan\Nette\Tracing\Support\FileHashes;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Cache\Cache;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function is_array;
use function is_string;
use function sha1;
use function sort;

// The component tree's answers kept in PHPStan's cache directory across runs and processes, valid while every file the
// trace read has its recorded content and every class the trace or a read first-party file names and the reflection
// did not know is still absent: a warm validation hashes files and reflects, and traces nothing. Salted by the code that
// traces and the configuration types depend on.
final class ChildAnswerStore
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-component-children-';

	private Cache $cache;

	private ReflectionProvider $reflectionProvider;

	private Parser $parser;

	private FileHashes $fileHashes;

	private ?PhpstanConfigSalt $configSalt;

	private ?string $identity = null;

	/** @var array<string, list<string>> */
	private array $absentNamed = [];

	public function __construct(
		Cache $cache,
		ReflectionProvider $reflectionProvider,
		Parser $parser,
		?FileHashes $fileHashes = null,
		?PhpstanConfigSalt $configSalt = null
	)
	{
		$this->cache = $cache;
		$this->reflectionProvider = $reflectionProvider;
		$this->parser = $parser;
		$this->fileHashes = $fileHashes ?? new FileHashes();
		$this->configSalt = $configSalt;
	}

	/**
	 * @return array{ChildAnswer, array<string, true>, array<string, true>}|null
	 */
	public function load(string $key): ?array
	{
		$stored = $this->cache->load(self::CACHE_KEY . sha1($key), $this->identity());
		if (
			!is_array($stored)
			|| !is_array($stored['answer'] ?? null)
			|| !is_array($stored['hashes'] ?? null)
			|| !is_array($stored['absent'] ?? null)
		) {
			return null;
		}

		$files = [];
		foreach ($stored['hashes'] as $file => $hash) {
			if (!is_string($file) || !is_string($hash) || $this->fileHashes->of($file) !== $hash) {
				return null;
			}

			$files[$file] = true;
		}

		$absent = [];
		foreach ($stored['absent'] as $className) {
			if (!is_string($className) || $this->reflectionProvider->hasClass($className)) {
				return null;
			}

			$absent[$className] = true;
		}

		/** @var array{list<string>, Certainty::*, list<string>, list<string>, Certainty::*|null, list<string>, bool} $answer */
		$answer = $stored['answer'];

		return [ChildAnswer::fromArray($answer), $files, $absent];
	}

	/**
	 * @param array<string, true> $files
	 * @param array<string, true> $absent
	 */
	public function save(string $key, ChildAnswer $answer, array $files, array $absent): void
	{
		foreach ($answer->getReadFiles() as $file) {
			foreach ($this->absentNamed($file) as $className) {
				$absent[$className] = true;
			}
		}

		$hashes = [];
		$sortedFiles = array_keys($files);
		sort($sortedFiles);
		foreach ($sortedFiles as $file) {
			$hashes[$file] = $this->fileHashes->of($file);
		}

		$sortedAbsent = array_keys($absent);
		sort($sortedAbsent);
		$this->cache->save(self::CACHE_KEY . sha1($key), $this->identity(), [
			'answer' => $answer->toArray(),
			'hashes' => $hashes,
			'absent' => $sortedAbsent,
		]);
	}

	/**
	 * @return list<string>
	 */
	private function absentNamed(string $file): array
	{
		if (isset($this->absentNamed[$file])) {
			return $this->absentNamed[$file];
		}

		$absent = [];
		$nodes = (new NodeFinder())->find(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node instanceof New_
				|| $node instanceof StaticCall
				|| $node instanceof ClassConstFetch
				|| $node instanceof StaticPropertyFetch
				|| $node instanceof Instanceof_,
		);
		foreach ($nodes as $node) {
			if (
				!($node instanceof New_
				|| $node instanceof StaticCall
				|| $node instanceof ClassConstFetch
				|| $node instanceof StaticPropertyFetch
				|| $node instanceof Instanceof_)
				|| !$node->class instanceof Name
				|| $node->class->isSpecialClassName()
			) {
				continue;
			}

			$name = $node->class->toString();
			if (!$this->reflectionProvider->hasClass($name)) {
				$absent[$name] = true;
			}
		}

		$names = array_keys($absent);
		sort($names);

		return $this->absentNamed[$file] = $names;
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION
			. '|' . ComponentTracingCodeVersion::get()
			. '|' . ($this->configSalt === null ? '' : $this->configSalt->get());
	}

}
