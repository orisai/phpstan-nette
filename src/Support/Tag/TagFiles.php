<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\StubFilesProvider;
use PHPStan\Reflection\ClassReflection;
use function array_key_exists;
use function array_values;
use function dirname;
use function file_get_contents;
use function realpath;
use function strpos;
use function strtolower;
use const DIRECTORY_SEPARATOR;

/**
 * Whether a file of a class or of a class it extends, implements or uses spells a tag at all, its own file or a stub
 * file declaring it, so a class or a method of a class none of whose files does is passed over.
 */
final class TagFiles
{

	private const Prefix = '@orisai-';

	private StubFilesProvider $stubFilesProvider;

	private Parser $stubParser;

	/** @var array<string, array<string, bool>> by needle, by class */
	private array $classes = [];

	/** @var array<string, string|null> by file, its text only when it spells a tag at all */
	private array $texts = [];

	/** @var list<string>|null the stub files that spell a tag */
	private ?array $taggedStubFiles = null;

	/** @var array<string, array<string, string>>|null by lowercased class and method name */
	private ?array $stubDocComments = null;

	/** @var array<string, string> by lowercased class name */
	private array $stubClassDocComments = [];

	public function __construct(StubFilesProvider $stubFilesProvider, Parser $stubParser)
	{
		$this->stubFilesProvider = $stubFilesProvider;
		$this->stubParser = $stubParser;
	}

	/**
	 * @param string $needle a tag or the prefix of tags, starting with @orisai-
	 */
	public function mayWrite(ClassReflection $class, string $needle): bool
	{
		$name = $class->getName();
		if (isset($this->classes[$needle][$name])) {
			return $this->classes[$needle][$name];
		}

		$this->classes[$needle][$name] = false;
		$file = $class->getFileName();
		$parent = $class->getParentClass();
		$may = ($file !== null && $this->spells($file, $needle))
			|| $this->stubSpells($name, $needle)
			|| ($parent !== null && $this->mayWrite($parent, $needle));
		foreach ($may ? [] : [...array_values($class->getImmediateInterfaces()), ...array_values(
			$class->getTraits(),
		)] as $related) {
			if ($this->mayWrite($related, $needle)) {
				$may = true;

				break;
			}
		}

		return $this->classes[$needle][$name] = $may;
	}

	/**
	 * The docblock a stub file gives the method of the class, when it spells a tag.
	 */
	public function stubDocComment(ClassReflection $class, string $method): ?string
	{
		return $this->stubDocComments()[strtolower($class->getName())][strtolower($method)] ?? null;
	}

	/**
	 * The stub files that spell a tag, parsed.
	 *
	 * @param bool $withShipped whether those of the library are among them
	 * @return array<string, array<Node>> by file
	 */
	public function getTaggedStubs(bool $withShipped): array
	{
		$shipped = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'stubs' . DIRECTORY_SEPARATOR;
		$stubs = [];
		foreach ($this->taggedStubFiles() as $file) {
			if ($withShipped || strpos((string) realpath($file), $shipped) !== 0) {
				$stubs[$file] = $this->stubParser->parseFile($file);
			}
		}

		return $stubs;
	}

	/**
	 * @return list<string>
	 */
	private function taggedStubFiles(): array
	{
		if ($this->taggedStubFiles === null) {
			$this->taggedStubFiles = [];
			foreach ($this->stubFilesProvider->getStubFiles() as $file) {
				if (strpos((string) file_get_contents($file), self::Prefix) !== false) {
					$this->taggedStubFiles[] = $file;
				}
			}
		}

		return $this->taggedStubFiles;
	}

	private function spells(string $file, string $needle): bool
	{
		if (!array_key_exists($file, $this->texts)) {
			$text = (string) file_get_contents($file);
			$this->texts[$file] = strpos($text, self::Prefix) !== false ? $text : null;
		}

		$text = $this->texts[$file];

		return $text !== null && strpos($text, $needle) !== false;
	}

	private function stubSpells(string $class, string $needle): bool
	{
		$methods = $this->stubDocComments()[strtolower($class)] ?? [];
		if (strpos($this->stubClassDocComments[strtolower($class)] ?? '', $needle) !== false) {
			return true;
		}

		foreach ($methods as $docComment) {
			if (strpos($docComment, $needle) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private function stubDocComments(): array
	{
		if ($this->stubDocComments !== null) {
			return $this->stubDocComments;
		}

		$docComments = [];
		$finder = new NodeFinder();
		foreach ($this->getTaggedStubs(true) as $nodes) {
			foreach ($finder->findInstanceOf($nodes, ClassLike::class) as $classLike) {
				$className = DeclaredNames::ofClass($classLike);
				if ($className === null) {
					continue; // @codeCoverageIgnore only an anonymous class has no name, and a stub declares none
				}

				$classDocComment = $classLike->getDocComment();
				if ($classDocComment !== null && strpos($classDocComment->getText(), self::Prefix) !== false) {
					$this->stubClassDocComments[strtolower($className)] = $classDocComment->getText();
				}

				foreach ($classLike->getMethods() as $method) {
					$docComment = $method->getDocComment();
					if ($docComment === null || strpos($docComment->getText(), self::Prefix) === false) {
						continue;
					}

					$docComments[strtolower($className)][$method->name->toLowerString()]
						= $docComment->getText();
				}
			}
		}

		return $this->stubDocComments = $docComments;
	}

}
