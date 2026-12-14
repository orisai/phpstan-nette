<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Reflection;

use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use PhpParser\Modifiers;
use PhpParser\Node\Identifier as IdentifierNode;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PHPStan\BetterReflection\Identifier\Identifier;
use PHPStan\BetterReflection\Identifier\IdentifierType;
use PHPStan\BetterReflection\Reflection\Reflection;
use PHPStan\BetterReflection\Reflector\Reflector;
use PHPStan\BetterReflection\SourceLocator\Ast\Strategy\NodeToReflection;
use PHPStan\BetterReflection\SourceLocator\Located\LocatedSource;
use PHPStan\BetterReflection\SourceLocator\Type\SourceLocator;
use PHPStan\Reflection\BetterReflection\SourceLocator\OptimizedSingleFileSourceLocatorRepository;
use function glob;
use function pathinfo;
use function strlen;
use function strncmp;
use function strtolower;
use const PATHINFO_FILENAME;

final class LatteTemplateSourceLocator implements SourceLocator
{

	private const CLASS_NAME_PREFIX = 'LatteTpl_';

	private const SLICE_CLASS_NAME_PREFIX = 'LatteSlice_';

	private const DISCOVERY_CLASS_NAME_PREFIX = 'LatteDiscovery_';

	private const EDGE_CLASS_NAME_PREFIX = 'LatteEdge_';

	private OptimizedSingleFileSourceLocatorRepository $repository;

	private LatteUniverse $universe;

	private string $sliceStoreDirPath;

	private ?string $discoveryStoreDirPath;

	private bool $enabled;

	/** @var array<string, string>|null */
	private ?array $classNameToFile = null;

	/** @var array<string, string>|null */
	private ?array $edgeClassNameToFile = null;

	public function __construct(
		OptimizedSingleFileSourceLocatorRepository $repository,
		LatteUniverse $universe,
		string $sliceStoreDirPath,
		bool $enabled,
		?string $discoveryStoreDirPath = null
	)
	{
		$this->repository = $repository;
		$this->universe = $universe;
		$this->sliceStoreDirPath = $sliceStoreDirPath;
		$this->discoveryStoreDirPath = $discoveryStoreDirPath;
		$this->enabled = $enabled;
	}

	public function locateIdentifier(Reflector $reflector, Identifier $identifier): ?Reflection
	{
		if (!$this->enabled || !$identifier->isClass()) {
			return null;
		}

		$className = $identifier->getName();
		if (strncmp($className, self::EDGE_CLASS_NAME_PREFIX, strlen(self::EDGE_CLASS_NAME_PREFIX)) === 0) {
			return $this->edgeClass($reflector, $className);
		}

		if (!self::looksLikeTemplateClass($className)) {
			return null;
		}

		$file = $this->fileFor($className);
		if ($file === null) {
			return null;
		}

		return $this->repository->getOrCreate($file)->locateIdentifier($reflector, $identifier);
	}

	/** The file declaring a template, slice or discovery class; a miss re-reads the stores, written during the run. */
	private function fileFor(string $className): ?string
	{
		$key = strtolower($className);
		$file = $this->getClassNameToFile()[$key] ?? null;
		if ($file !== null) {
			return $file;
		}

		$this->classNameToFile = null;

		return $this->getClassNameToFile()[$key] ?? null;
	}

	/**
	 * The empty class a dependency edge names its neighbour template by, declared in the template's file; not listed by
	 * locateIdentifiersByType().
	 */
	private function edgeClass(Reflector $reflector, string $className): ?Reflection
	{
		if ($this->edgeClassNameToFile === null) {
			$this->edgeClassNameToFile = [];
			foreach ($this->universe->files() as $file) {
				$edgeClassName = TemplateClassName::edgeForPath($this->universe->relativePath($file));
				$this->edgeClassNameToFile[strtolower($edgeClassName)] = $file;
			}
		}

		$file = $this->edgeClassNameToFile[strtolower($className)] ?? null;
		if ($file === null) {
			return null;
		}

		$declaredName = TemplateClassName::edgeForPath($this->universe->relativePath($file));
		$prefix = '<?php ';
		$source = $prefix . 'final class ' . $declaredName . ' {}';
		$node = new Class_(new IdentifierNode($declaredName), ['flags' => Modifiers::FINAL], [
			'startLine' => 1,
			'endLine' => 1,
			'startFilePos' => strlen($prefix),
			'endFilePos' => strlen($source) - 1,
		]);
		$node->namespacedName = new FullyQualified($declaredName);

		return (new NodeToReflection())(
			$reflector,
			$node,
			new LocatedSource($source, $declaredName, $file),
			null,
		);
	}

	/**
	 * @return list<Reflection>
	 */
	public function locateIdentifiersByType(Reflector $reflector, IdentifierType $identifierType): array
	{
		if (!$this->enabled || !$identifierType->isClass()) {
			return [];
		}

		$reflections = [];
		foreach ($this->getClassNameToFile() as $className => $file) {
			$reflection = $this->repository->getOrCreate($file)->locateIdentifier(
				$reflector,
				new Identifier($className, $identifierType),
			);
			if ($reflection !== null) {
				$reflections[] = $reflection;
			}
		}

		return $reflections;
	}

	private static function looksLikeTemplateClass(string $className): bool
	{
		return strncmp($className, self::CLASS_NAME_PREFIX, strlen(self::CLASS_NAME_PREFIX)) === 0
			|| strncmp($className, self::SLICE_CLASS_NAME_PREFIX, strlen(self::SLICE_CLASS_NAME_PREFIX)) === 0
			|| strncmp($className, self::DISCOVERY_CLASS_NAME_PREFIX, strlen(self::DISCOVERY_CLASS_NAME_PREFIX)) === 0;
	}

	/**
	 * @return array<string, string>
	 */
	private function getClassNameToFile(): array
	{
		if ($this->classNameToFile === null) {
			$this->classNameToFile = $this->buildClassNameToFile();
		}

		return $this->classNameToFile;
	}

	/**
	 * @return array<string, string>
	 */
	private function buildClassNameToFile(): array
	{
		$map = [];
		foreach ($this->universe->files() as $file) {
			$className = TemplateClassName::forPath($this->universe->relativePath($file));
			$map[strtolower($className)] = $file;
		}

		foreach ($this->sliceFiles() as $file) {
			$className = pathinfo($file, PATHINFO_FILENAME);
			$map[strtolower($className)] = $file;
		}

		foreach ($this->discoveryFiles() as $file) {
			$className = pathinfo($file, PATHINFO_FILENAME);
			$map[strtolower($className)] = $file;
		}

		return $map;
	}

	/**
	 * The slice files, each named by its class.
	 *
	 * @return list<string>
	 */
	private function sliceFiles(): array
	{
		$files = glob($this->sliceStoreDirPath . '/' . self::SLICE_CLASS_NAME_PREFIX . '*.php');

		return $files === false ? [] : $files;
	}

	/**
	 * The discovery store files, each named by its class; class-index.php does not match.
	 *
	 * @return list<string>
	 */
	private function discoveryFiles(): array
	{
		if ($this->discoveryStoreDirPath === null) {
			return [];
		}

		$files = glob($this->discoveryStoreDirPath . '/' . self::DISCOVERY_CLASS_NAME_PREFIX . '*.php');

		return $files === false ? [] : $files;
	}

}
