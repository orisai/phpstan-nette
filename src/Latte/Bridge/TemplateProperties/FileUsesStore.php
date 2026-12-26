<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Cache\Cache;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function is_array;
use function sha1;

/**
 * The FileUses of each first-party file, kept per content hash for every process.
 *
 * @phpstan-import-type Facts from FileUses
 */
final class FileUsesStore
{

	public const FORMAT_VERSION = 1;

	public const VARIABLE_KEY = 'file-uses|';

	private const CACHE_KEY = 'orisai-nette-file-uses-';

	private Parser $parser;

	private Cache $cache;

	private FileHashes $fileHashes;

	private OpenQuestions $questions;

	private string $phpVersion;

	/** @var array<string, FileUses> */
	private array $files = [];

	public function __construct(
		Parser $parser,
		Cache $cache,
		FileHashes $fileHashes,
		OpenQuestions $questions,
		?PhpVersion $phpVersion = null
	)
	{
		$this->parser = $parser;
		$this->cache = $cache;
		$this->fileHashes = $fileHashes;
		$this->questions = $questions;
		$this->phpVersion = $phpVersion === null ? '' : (string) $phpVersion->getVersionId();
	}

	/**
	 * @return FileUses|null null for a file that does not parse
	 */
	public function of(string $file): ?FileUses
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = self::VARIABLE_KEY . self::FORMAT_VERSION . '|' . LatteCodeVersion::get() . '|' . $this->phpVersion . '|'
			. $this->fileHashes->of($file);
		$stored = $this->cache->load($key, $variableKey);
		if (is_array($stored)) {
			/** @var Facts $stored */
			return $this->files[$file] = FileUses::fromFacts($stored);
		}

		$this->questions->computing('file uses');
		try {
			$uses = FileUses::of($this->parser->parseFile($file));
		} catch (ParserErrorsException $e) {
			return null;
		}

		$this->cache->save($key, $variableKey, $uses->toFacts());

		return $this->files[$file] = $uses;
	}

	/** Drops what this process holds; the stored entries stay. */
	public function release(): void
	{
		$this->files = [];
	}

}
