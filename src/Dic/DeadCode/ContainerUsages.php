<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\DeadCode;

use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use PHPStan\Cache\Cache;
use function is_array;
use function sha1;
use const PHP_VERSION_ID;

/**
 * What a compiled container calls, parsed once per its content and kept for every process and later run.
 */
final class ContainerUsages
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-dic-usages-';

	private ContainerUsageExtractor $extractor;

	private Cache $cache;

	private OpenQuestions $questions;

	private ?string $identity;

	public function __construct(
		ContainerUsageExtractor $extractor,
		Cache $cache,
		OpenQuestions $questions,
		?string $codeVersion = null
	)
	{
		$this->extractor = $extractor;
		$this->cache = $cache;
		$this->questions = $questions;
		$this->identity = $codeVersion === null ? null : self::identityOf($codeVersion);
	}

	/**
	 * @return array<string, array<string, true>> the methods called on the objects of each class
	 */
	public function of(string $file): array
	{
		$code = $this->extractor->read($file);
		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity() . '|' . sha1($code);
		/** @var array<string, array<string, true>>|null $stored */
		$stored = $this->cache->load($key, $variableKey);
		if (is_array($stored)) {
			return $stored;
		}

		$this->questions->computing('dic usages');
		$usages = $this->extractor->extract($code, $file);
		$this->cache->save($key, $variableKey, $usages);

		return $usages;
	}

	private function identity(): string
	{
		return $this->identity ??= self::identityOf(sha1(SourceTreeDigest::of(['Dic/DeadCode' => __DIR__])));
	}

	/**
	 * The identity of an extraction, which parses with the host's PHP version and the installed parser.
	 */
	private static function identityOf(string $codeVersion): string
	{
		$installed = NetteInstalledVersions::get();
		$phpstan = $installed->getVersion('phpstan/phpstan') ?? '';
		$parser = $installed->getVersion('nikic/php-parser') ?? '';

		return self::FORMAT_VERSION . '|' . $codeVersion . '|' . PHP_VERSION_ID . '|' . $phpstan . '|' . $parser;
	}

}
