<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_values;
use function basename;
use function dirname;
use function natsort;
use function sprintf;
use function strpos;

/**
 * The component an override of offsetGet() gives, read in bodies of every kind and on paths below it.
 */
final class OverriddenReadsSpawnTest extends BaseTestCase
{

	private const CONTROLS = <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

/** @orisai-nette-component-scope anyone any */ final class Inner extends Control
{

}

/** @orisai-nette-component-scope anyone any */ final class Holding extends Control
{

	protected function createComponentHeld(): Inner
	{
		return new Inner();
	}

}

/** @orisai-nette-component-scope anyone any */ final class Wide extends Control
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return new Holding();
	}

	protected function createComponentGrid(): Holding
	{
		return new Holding();
	}

}
PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('overridden-reads');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testALocalIsFollowedInABodyOfEveryKind(): void
	{
		$this->project->write('src/Controls.php', self::CONTROLS);
		$this->project->write('src/Bodies.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Hooked
{

	public Wide $wide;

	public string $name {
		get {
			$grid = $this->wide['grid'];
			$grid['hook']->getName();
			$plain = new Holding();
			$plain['certain']->getName();

			return '';
		}
	}

}

trait Reads
{

	public function trait(Wide $wide): void
	{
		$grid = $wide['grid'];
		$grid['trait']->getName();
	}

}

final class Reader
{

	use Reads;

	public function anonymous(): object
	{
		return new class {

			public function read(Wide $wide): void
			{
				$grid = $wide['grid'];
				$grid['anonymous']->getName();
			}

		};
	}

}

function reading(Wide $wide): void
{
	$grid = $wide['grid'];
	$grid['function']->getName();
}
PHP);

		$nested = " of Holding is read from a component given by Wide::offsetGet(), which overrides the component model's: the"
			. ' read is not checked.';
		self::assertSame([
			"Bodies.php:11 orisai.nette.component.childReadOpaque Component 'hook'" . $nested,
			"Bodies.php:13 orisai.nette.component.noSuchComponent Component 'certain' does not exist on Holding.",
			"Bodies.php:27 orisai.nette.component.childReadOpaque Component 'trait'" . $nested,
			"Bodies.php:44 orisai.nette.component.childReadOpaque Component 'anonymous'" . $nested,
			"Bodies.php:55 orisai.nette.component.childReadOpaque Component 'function'" . $nested,
		], $this->findings(['phpVersion' => 80_400]));
	}

	public function testAPathBelowTheGivenComponentIsReadOnTheDeclaredClass(): void
	{
		$this->project->write('src/Controls.php', self::CONTROLS);
		$this->project->write('src/Declaring.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-scope anyone any */ final class Declaring extends Nette\Application\UI\Control
{

	/** @param mixed $name */
	public function offsetGet($name): Holding
	{
		return new Holding();
	}

	protected function createComponentSame(): Holding
	{
		return new Holding();
	}

	protected function createComponentOther(): Inner
	{
		return new Inner();
	}

	public function reads(string $name): void
	{
		\PHPStan\dumpType($this['other']['held']);
		$this['other']['held']['nope']->getName();
		$this['same']['held']['nope']->getName();
		\PHPStan\dumpType($this[$name]['held']);
		foreach (['other', 'same'] as $key) {
			\PHPStan\dumpType($this[$key]['held']);
			$this[$key]['nope']->getName();
		}

		\PHPStan\dumpType($this['a b']['held']);
		$inner = $this['other']['held'];
		$inner['nope']->getName();
	}

	public function wide(Wide $wide): void
	{
		$wide['grid']['held']['nope']->getName();
	}

}

final class Outer extends Nette\Application\UI\Control
{

	/** @param mixed $name */
	public function offsetGet($name): Declaring
	{
		return new Declaring();
	}

	protected function createComponentOther(): Inner
	{
		return new Inner();
	}

	public function reads(): void
	{
		\PHPStan\dumpType($this['other']['other']);
	}

}
PHP);

		self::assertSame([
			'Declaring.php:24 phpstan.dumpType Dumped type: Inner',
			"Declaring.php:25 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Inner.",
			"Declaring.php:26 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Inner.",
			'Declaring.php:27 phpstan.dumpType Dumped type: Inner',
			'Declaring.php:29 phpstan.dumpType Dumped type: Inner',
			"Declaring.php:30 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Holding.",
			"Declaring.php:33 orisai.nette.component.childReadOpaque Component 'a b' of Declaring is read through"
				. " Declaring::offsetGet(), which overrides the component model's: the read is not checked.",
			'Declaring.php:33 phpstan.dumpType Dumped type: Inner',
			"Declaring.php:35 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Inner.",
			"Declaring.php:40 orisai.nette.component.childReadOpaque Component 'nope' of Inner is read from a component given by"
				. " Wide::offsetGet(), which overrides the component model's: the read is not checked.",
			'Declaring.php:61 phpstan.dumpType Dumped type: Holding',
		], $this->findings([]));
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function dataSubclass(): iterable
	{
		$may = ' orisai.nette.component.possiblyNoSuchComponent Component \'%s\' may not exist on %s.';
		$not = ' orisai.nette.component.noSuchComponent Component \'%s\' does not exist on %s.';

		$invalid = [
			"Extended.php:84 orisai.nette.component.shapeInvalidComponentName Component path 'a b' has an invalid segment 'a b'.",
			'Extended.php:85' . sprintf($may, 'a b', 'Holding'),
		];

		yield 'a closed project' => ['closed', [
			'Extended.php:13' . sprintf($may, 'nope', 'Extended'),
			'Extended.php:14' . sprintf($may, 'nope', 'Holding'),
			'Extended.php:15' . sprintf($may, 'wired', 'Holding'),
			'Extended.php:17' . sprintf($may, 'nope', 'Holding'),
			'Extended.php:35' . sprintf($not, 'nope', 'Extended'),
			'Extended.php:36' . sprintf($not, 'nope', 'Holding'),
			'Extended.php:57' . sprintf($not, 'nope', 'Extensible'),
			'Extended.php:58' . sprintf($not, 'nope', 'Holding'),
			...$invalid,
		]];

		yield 'an open project' => ['open', [
			'Extended.php:13' . sprintf($not, 'nope', 'Extended'),
			'Extended.php:14' . sprintf($may, 'nope', 'Holding'),
			'Extended.php:15' . sprintf($may, 'wired', 'Holding'),
			'Extended.php:17' . sprintf($not, 'nope', 'Holding'),
			'Extended.php:19' . sprintf($not, 'nope', 'Extended'),
			'Extended.php:35' . sprintf($not, 'nope', 'Extended'),
			'Extended.php:36' . sprintf($not, 'nope', 'Holding'),
			'Extended.php:57' . sprintf($not, 'nope', 'Extensible'),
			'Extended.php:58' . sprintf($not, 'nope', 'Holding'),
			...$invalid,
		]];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataSubclass
	 */
	public function testAnOverrideOfAScannedSubclassLeavesTheReadsPossible(string $projectType, array $expected): void
	{
		$this->project->write('src/Controls.php', self::CONTROLS);
		$this->project->write('src/Wiring.php', <<<'PHP'
<?php declare(strict_types = 1);

function wire(Holding $holding): void
{
	$holding->addComponent(new Inner(), 'wired');
}
PHP);
		$this->project->write('src/Extended.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-scope anyone any */ class Extended extends Nette\Application\UI\Control
{

	protected function createComponentGrid(): Holding
	{
		return new Holding();
	}

	public function reads(): void
	{
		$this['nope']->getName();
		$this['grid']['nope']->getName();
		$this['grid']['wired']->getName();
		$this['grid']['held']->getName();
		$this->getComponent('grid')['nope']->getName();
		try {
			$this['nope']->getName();
			$this['grid']['nope']->getName();
			$this['grid']['wired']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}

final class Exact
{

	public function read(): void
	{
		$extended = new Extended();
		$extended['nope']->getName();
		$extended['grid']['nope']->getName();
	}

}

class Extensible extends Nette\Application\UI\Control
{

	protected function createComponentGrid(): Holding
	{
		return new Holding();
	}

}

final class NotExtended
{

	public function read(Extensible $extensible): void
	{
		$extensible['grid']['held']->getName();
		$extensible['nope']->getName();
		$extensible['grid']['nope']->getName();
	}

}

final class Extending extends Extended
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return new Holding();
	}

}

class Named extends Nette\Application\UI\Control
{

	protected function createComponentGrid(): Holding
	{
		return new Holding();
	}

	public function reads(): void
	{
		$this['a b']->getName();
		$this['grid']['a b']->getName();
	}

}

final class NamedExtending extends Named
{

	/** @param mixed $name */
	public function offsetGet($name): Nette\ComponentModel\IComponent
	{
		return new Holding();
	}

}
PHP);

		self::assertSame($expected, $this->findings(['projectType' => $projectType]));
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @return list<string>
	 */
	private function findings(array $parameters): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + $parameters + [
				'projectType' => 'closed',
				'bootstrapFiles' => [dirname(__DIR__, 3) . '/tests/autoload.php'],
				'scanDirectories' => ['src'],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			if (
				($identifier !== 'phpstan.dumpType' && strpos($identifier, 'orisai.') !== 0)
				// The tests leave most tags of the shared controls unused.
				|| $identifier === 'orisai.nette.component.unusedTag'
			) {
				continue;
			}

			$findings[] = sprintf(
				'%s:%d %s %s',
				basename($message['file']),
				$message['line'],
				$identifier,
				$message['message'],
			);
		}

		natsort($findings);

		return array_values($findings);
	}

}
