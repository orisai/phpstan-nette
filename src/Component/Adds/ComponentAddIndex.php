<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function get_loaded_extensions;
use function implode;
use function is_array;
use function is_string;
use function sha1;
use function sha1_file;
use function sort;
use const PHP_VERSION;

/**
 * @phpstan-import-type AddData from ComponentAdd
 */
// Every first-party write that may add a child to a container, as plain facts per file: `addComponent()`,
// `offsetSet()`, an element write (`$x['name'] = …`, `$x[] = …`, `??=`, `++`, destructuring and `foreach` targets), a
// dynamic method call and a callable array that may name either, each with the name it adds (a literal, a class
// constant, or none) and the origins its receiver may come from; and every call handing a value that may be an object
// to another function, method or constructor, which may be code the index does not read. Kept per file under its
// content hash, so a worker and a warm run parse no file.
final class ComponentAddIndex
{

	public const FORMAT_VERSION = 2;

	private const CACHE_KEY = 'orisai-nette-component-adds-';

	/** @var list<string> */
	private array $paths;

	private FileFinder $fileFinder;

	private Parser $parser;

	private Cache $cache;

	private string $identity;

	/** @var array<string, array{list<ComponentAdd>, list<string>}> */
	private array $files = [];

	/** @var array{list<ComponentAdd>, list<string>}|null */
	private ?array $all = null;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(
		array $paths,
		FileFinder $fileFinder,
		Parser $parser,
		Cache $cache,
		?PhpVersion $phpVersion = null
	)
	{
		$this->paths = $paths;
		$this->fileFinder = $fileFinder;
		$this->parser = $parser;
		$this->cache = $cache;
		$extensions = get_loaded_extensions();
		sort($extensions);
		$this->identity = self::FORMAT_VERSION . '|' . ($phpVersion === null ? '' : $phpVersion->getVersionId()) . '|'
			. PHP_VERSION . '|' . sha1(implode(',', $extensions));
	}

	// The facts of a file computed while its parse is at hand, kept for the workers and later runs, not in this process.
	public function prime(string $file): void
	{
		if (!isset($this->files[$file])) {
			$this->stored($file);
		}
	}

	/**
	 * @return list<ComponentAdd>
	 */
	public function adds(): array
	{
		return $this->all()[0];
	}

	/**
	 * The classes the first-party files declare.
	 *
	 * @return list<string>
	 */
	public function classes(): array
	{
		return $this->all()[1];
	}

	/**
	 * @return array{list<ComponentAdd>, list<string>}
	 */
	private function all(): array
	{
		if ($this->all === null) {
			$files = $this->fileFinder->findFiles($this->paths)->getFiles();
			sort($files);
			$adds = [];
			$classes = [];
			foreach ($files as $file) {
				[$fileAdds, $fileClasses] = $this->factsOf($file);
				foreach ($fileAdds as $add) {
					$adds[] = $add;
				}

				foreach ($fileClasses as $class) {
					$classes[] = $class;
				}
			}

			$this->all = [$adds, $classes];
		}

		return $this->all;
	}

	/**
	 * @return array{list<ComponentAdd>, list<string>}
	 */
	public function factsOf(string $file): array
	{
		if (isset($this->files[$file])) {
			return $this->files[$file];
		}

		$stored = $this->stored($file);
		$adds = [];
		foreach ($stored[0] as $data) {
			$adds[] = ComponentAdd::fromArray($file, $data);
		}

		return $this->files[$file] = [$adds, $stored[1]];
	}

	/**
	 * @return array{list<AddData>, list<string>}
	 */
	private function stored(string $file): array
	{
		$hash = @sha1_file($file);
		if (!is_string($hash)) {
			return [[], []];
		}

		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity . '|' . $hash;
		$stored = $this->cache->load($key, $variableKey);
		if (!is_array($stored)) {
			$stored = (new ComponentAddExtractor())->extract($this->parse($file));
			$this->cache->save($key, $variableKey, $stored);
		}

		/** @var array{list<AddData>, list<string>} $stored */
		return $stored;
	}

	/**
	 * @return array<Node>
	 */
	private function parse(string $file): array
	{
		try {
			return $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return [];
		}
	}

}
