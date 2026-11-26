<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Error;
use FilesystemIterator;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\Container;
use Nette\Forms\Container as FormsContainer;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use stdClass;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeChild;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeContainer;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use TypeError;
use function basename;
use function dirname;
use function file_get_contents;
use function is_string;
use function iterator_to_array;
use function preg_match_all;
use function sort;
use function str_replace;
use function trim;
use const DIRECTORY_SEPARATOR;
use const PREG_SET_ORDER;

// What the component adds index takes from the installed nette/component-model and nette/application: an element write
// adds under the name it spells, one without a name under the child's own name, nette/application's form adds itself to
// the container its constructor is given, setParent() alone adds nothing, and no other method of the nette packages adds
// a child to a container it is handed. A value that is no component is never added, an operator other than `??=` on a
// child adds nothing.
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

	/**
	 * @param mixed $value
	 *
	 * @dataProvider provideValuesThatAreNoComponents
	 */
	public function testAValueThatIsNoComponentIsNeverAdded($value): void
	{
		$writes = [
			static function (TreeProbeContainer $container, $value): void {
				$container['written'] = $value;
			},
			static function (TreeProbeContainer $container, $value): void {
				$container[] = $value;
			},
			static function (TreeProbeContainer $container, $value): void {
				$container->offsetSet('written', $value);
			},
			static function (TreeProbeContainer $container, $value): void {
				$container->addComponent($value, 'written');
			},
		];
		foreach ($writes as $write) {
			$container = new TreeProbeContainer();
			try {
				$write($container, $value);
				self::fail('a value that is no component was accepted');
			} catch (TypeError $e) {
				self::assertSame([], iterator_to_array($container->getComponents()));
			}
		}
	}

	/**
	 * @return iterable<string, array{mixed}>
	 */
	public static function provideValuesThatAreNoComponents(): iterable
	{
		yield 'closure' => [static function (): void {
		}];

		yield 'array' => [[new TreeProbeChild(), 'x']];

		yield 'string' => ['x'];

		yield 'int' => [1];

		yield 'float' => [1.5];

		yield 'bool' => [true];

		yield 'null' => [null];

		yield 'object' => [new stdClass()];
	}

	public function testAnOperatorOnAChildAddsNothing(): void
	{
		$container = new TreeProbeContainer();
		$child = new TreeProbeChild();
		$container['child'] = $child;
		try {
			// @phpstan-ignore assignOp.invalid
			$container['child'] .= 'x';
		} catch (Error $e) {
			// The child converts to no string.
		}

		try {
			$container['child']++;
		} catch (TypeError $e) {
			// PHP 8 increments no object, PHP 7.4 leaves it as it is.
		}

		self::assertSame(['child' => $child], iterator_to_array($container->getComponents()));
	}

	public function testACoalescingWriteAddsTheValueOfAMissingChild(): void
	{
		$container = new TreeProbeContainer();
		$child = new TreeProbeChild();
		$container['missing'] ??= $child;

		self::assertSame($child, $container->getComponent('missing', false));
	}

	public function testTheFormOfNetteApplicationAddsItselfToTheContainerItIsGiven(): void
	{
		$container = new TreeProbeContainer();
		$form = new Form($container, 'formed');

		self::assertSame($form, $container->getComponent('formed', false));
	}

	// What the analysis takes of a form part's ancestors (ruling 2026-11-26): the parent of a control is the container
	// it was added to, and lookup() of a class gives an object of it.
	public function testTheParentOfAFormControlIsItsContainerAndALookupGivesTheClassLookedUp(): void
	{
		$form = new Form();
		$row = $form->addContainer('row');
		$button = $row->addSubmit('remove');

		self::assertSame($row, $button->getParent());
		self::assertSame($row, $button->lookup(FormsContainer::class));
		self::assertSame($form, $button->lookup(Form::class));
		self::assertNull($button->lookup(Presenter::class, false));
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
