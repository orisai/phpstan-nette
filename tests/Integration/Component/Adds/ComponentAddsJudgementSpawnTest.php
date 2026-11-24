<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_map;
use function array_values;
use function str_replace;
use function strpos;

// A read the adds of every file decide is judged at the end of the run: a line ignore and a baseline entry ignore it, a
// warm run reports what a cold one does, a run of the reading file alone judges the other files from their syntax, and a
// value of a service PHPStan types as no container opens nothing (TypedAddsCollector).
final class ComponentAddsJudgementSpawnTest extends BaseTestCase
{

	private const CERTAIN = "JudgedPresenter.php:8 Component 'outside' does not exist on JudgedPresenter.";

	private const IGNORED_CERTAIN = "JudgedPresenter.php:9 Component 'other' does not exist on JudgedPresenter.";

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-judgement');
		$this->project->write('src/JudgedPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class JudgedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
		$this['other']->getName(); // @phpstan-ignore orisai.nette.component.noSuchComponent
		$this['third']->getName();
	}

}

PHP);
		$this->project->write('src/JudgedService.php', <<<'PHP'
<?php declare(strict_types = 1);

final class JudgedService
{

	/**
	 * @param mixed $value
	 */
	public function narrowed($value): void
	{
		if ($value instanceof JudgedPresenter) {
			$value->getName();
		}
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheJudgementHonoursIgnoresAndAgreesWarmColdAndAlone(): void
	{
		$parameters = ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
			'orisai' => ['nette' => ['packageType' => 'project']],
			'ignoreErrors' => [
				[
					'message' => "#^Component 'third' does not exist on JudgedPresenter\\.$#",
					'identifier' => 'orisai.nette.component.noSuchComponent',
					'path' => $this->project->path('src/JudgedPresenter.php'),
				],
			],
		];

		$cold = $this->findings($parameters, ['src']);
		$warm = $this->findings($parameters, ['src']);
		$alone = $this->findings($parameters, ['src'], [$this->project->path('src/JudgedPresenter.php')]);

		self::assertSame([self::CERTAIN], $cold);
		self::assertSame($cold, $warm);
		self::assertSame($cold, $alone);
		self::assertNotContains(self::IGNORED_CERTAIN, $cold);
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @param list<string> $paths
	 * @param list<string> $arguments
	 * @return list<string>
	 */
	private function findings(array $parameters, array $paths, array $arguments = []): array
	{
		$result = $this->project->analyse($parameters, $paths, [], $arguments);
		self::assertSame([], $result['errors'], $result['stderr']);

		return array_map(
			fn (array $message): string => str_replace($this->project->path('src') . '/', '', $message['file'])
				. ':' . $message['line'] . ' ' . $message['message'],
			array_values(array_filter(
				$result['messages'],
				static fn (array $message): bool => strpos(
					(string) $message['identifier'],
					'orisai.nette.component.',
				) === 0,
			)),
		);
	}

}
