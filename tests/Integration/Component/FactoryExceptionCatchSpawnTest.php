<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_diff;
use function array_values;
use function sprintf;

/**
 * A catch of the exception a component's factory declares is not dead around a read of the component.
 */
final class FactoryExceptionCatchSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('factory-exception-catch');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function dataTries(): iterable
	{
		yield 'getComponent()' => ["\$this->getComponent('risky');", false];

		yield 'an offset' => ["echo get_class(\$this['risky']);", false];

		yield 'a component of a component' => ["\$this->getComponent('calm-inner');", false];

		yield 'a read in a try catching something else' => [
			"try { \$this->getComponent('risky'); } catch (OtherFailure \$e) { echo 'other'; }",
			false,
		];

		yield 'a factory declaring nothing' => ["\$this->getComponent('calm');", true];

		yield 'a read whose exception is caught inside' => [
			"try { \$this->getComponent('risky'); } catch (RiskyFailure \$e) { echo 'inside'; }",
			true,
		];

		yield 'a read in a closure' => [
			"\$this->onRead[] = function (): void { \$this->getComponent('risky'); };",
			true,
		];
	}

	/**
	 * @dataProvider dataTries
	 */
	public function testACatchOfTheExceptionOfAFactoryIsNotDead(string $try, bool $dead): void
	{
		$this->project->write('src/RiskyBox.php', sprintf(<<<'PHP'
<?php declare(strict_types = 1);

final class RiskyFailure extends Exception
{

}

final class OtherFailure extends Exception
{

}

final class RiskyPart extends Nette\Application\UI\Control
{

	/** @throws RiskyFailure */
	protected function createComponentInner(): RiskyLeaf
	{
		return new RiskyLeaf();
	}

}

final class RiskyLeaf extends Nette\Application\UI\Control
{

}

final class RiskyBox extends Nette\Application\UI\Control
{

	/** @var list<Closure(): void> */
	public array $onRead = [];

	public function read(): void
	{
		try {
			%s
		} catch (RiskyFailure $e) {
			echo 'outside';
		}
	}

	/** @throws RiskyFailure */
	protected function createComponentRisky(): RiskyPart
	{
		return new RiskyPart();
	}

	protected function createComponentCalm(): RiskyPart
	{
		return new RiskyPart();
	}

}

PHP, $try));

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + ['level' => 8, 'exceptions' => ['implicitThrows' => false]],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$messages = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'catch.neverThrown') {
				$messages[] = $message['message'];
			}
		}

		$inner = 'Dead catch - OtherFailure is never thrown in the try block.';
		self::assertSame(
			$dead ? ['Dead catch - RiskyFailure is never thrown in the try block.'] : [],
			array_values(array_diff($messages, [$inner])),
		);
	}

}
