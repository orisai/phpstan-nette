<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use FilesystemIterator;
use Nette\Application\UI\Form;
use Nette\ComponentModel\Container;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeChild;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeContainer;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function basename;
use function dirname;
use function file_get_contents;
use function is_string;
use function preg_match_all;
use function sort;
use function str_replace;
use function trim;
use const DIRECTORY_SEPARATOR;
use const PREG_SET_ORDER;

// What the component adds index takes from the installed nette/component-model and nette/application: an element write
// adds under the name it spells, one without a name under the child's own name, nette/application's form adds itself to
// the container its constructor is given, setParent() alone adds nothing, and no other method of the nette packages adds
// a child to a container it is handed.
final class ComponentAddsRuntimeParityTest extends TestCase
{

	use VersionGroupGate;

	public function testAnElementWriteAddsUnderTheNameItSpells(): void
	{
		$container = new TreeProbeContainer();
		$child = new TreeProbeChild();
		$container['spelled'] = $child;

		self::assertSame($child, $container->getComponent('spelled', false));
	}

	public function testAnElementWriteWithoutANameAddsUnderTheChildsOwnName(): void
	{
		$container = new TreeProbeContainer();
		$child = new TreeProbeChild();
		// @phpstan-ignore method.internal
		$child->setParent(null, 'own');
		$container[] = $child;

		self::assertSame($child, $container->getComponent('own', false));
	}

	public function testTheFormOfNetteApplicationAddsItselfToTheContainerItIsGiven(): void
	{
		$container = new TreeProbeContainer();
		$form = new Form($container, 'formed');

		self::assertSame($form, $container->getComponent('formed', false));
	}

	public function testSetParentAloneAddsNothing(): void
	{
		$container = new TreeProbeContainer();
		$child = new TreeProbeChild();
		// @phpstan-ignore method.internal
		$child->setParent($container, 'unlisted');

		self::assertNull($container->getComponent('unlisted', false));
	}

	public function testNoOtherNetteMethodAddsAChildToAContainerItIsHanded(): void
	{
		$found = [];
		foreach (['nette/component-model', 'nette/application', 'nette/forms'] as $package) {
			$directory = self::vendorDirectory() . '/' . $package . '/src';
			foreach (self::phpFiles($directory) as $file) {
				$code = file_get_contents($file);
				self::assertTrue(is_string($code));
				preg_match_all('~(\$\w+)(\?)?->addComponent\(~', $code, $matches, PREG_SET_ORDER);
				foreach ($matches as $match) {
					if ($match[1] !== '$this') {
						$found[] = basename($file) . ' ' . $match[1];
					}
				}
			}
		}

		sort($found);
		$expected = ['Form.php $parent'];
		foreach ($found as $site) {
			if ($site === 'Blueprint.php $dummyForm') {
				continue;
			}

			self::assertContains($site, $expected, 'a nette method adding a child to a container it is handed');
		}

		self::assertContains('Form.php $parent', $found);
	}

	/**
	 * @return list<string>
	 */
	private static function phpFiles(string $directory): array
	{
		$files = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
		);
		foreach ($iterator as $file) {
			if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		sort($files);

		return $files;
	}

	private static function vendorDirectory(): string
	{
		$reflection = new ReflectionClass(Container::class);
		$file = $reflection->getFileName();
		self::assertTrue(is_string($file));

		return trim(str_replace(DIRECTORY_SEPARATOR, '/', dirname($file, 5)));
	}

}
