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

final class Inner extends Control
{

}

final class Holding extends Control
{

	protected function createComponentHeld(): Inner
	{
		return new Inner();
	}

}

final class Wide extends Control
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

final class Declaring extends Nette\Application\UI\Control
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
			if ($identifier !== 'phpstan.dumpType' && strpos($identifier, 'orisai.') !== 0) {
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
