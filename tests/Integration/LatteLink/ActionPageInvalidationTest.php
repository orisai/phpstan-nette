<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteLink;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;

/**
 * A link to an action without its methods in an unchanged file is judged again when the template of the action is
 * created or deleted, and when the lifecycle of its presenter changes.
 */
final class ActionPageInvalidationTest extends BaseTestCase
{

	private const NOT_FOUND = 'Source.php:11 :: orisai.nette.link.actionNotFound :: '
		. "Link destination ':Target:shown' names action 'shown', but LinkApp\\TargetPresenter has neither actionShown(), "
		. 'renderShown() nor a template for it.';

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked workers' => [false];
		yield 'spawned workers' => [true];
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testTheLinkFollowsTheTemplateAndTheLifecycle(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 3),
			'action-page-invalidation',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/../Link/Invalidation/link-invalidation.neon',
				$paths,
				$tmpDir,
				['orisai.nette.dic.containerLoader' => $paths[0] . '/loader.php'],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('loader.php', self::loader());
			$scenario->write('Source.php', self::source());
			$scenario->write('Target.php', self::target(''));
			$first = $scenario->settle();
			self::assertSame([self::NOT_FOUND], self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('templates/Target/shown.latte', "shown\n");
			$created = $scenario->run();
			self::assertSame(['Source.php'], $created->getAnalysedFiles(), $created->getDiagnostics());
			self::assertSame([], self::findings($created));

			$scenario->delete('templates/Target/shown.latte');
			$deleted = $scenario->run();
			self::assertSame(['Source.php'], $deleted->getAnalysedFiles(), $deleted->getDiagnostics());
			self::assertSame([self::NOT_FOUND], self::findings($deleted));

			$scenario->write('Target.php', self::target('$this->redirect(\'Source:\');'));
			$redirected = $scenario->run();
			self::assertSame(
				['Source.php', 'Target.php'],
				$redirected->getAnalysedFiles(),
				$redirected->getDiagnostics(),
			);
			self::assertSame([], self::findings($redirected));
			self::assertSame([], self::findings($scenario->cold()));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match('~ :: orisai\.nette\.link\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function loader(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

return new Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer('LinkApp\*Presenter');

PHP;
	}

	private static function source(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class SourcePresenter extends Presenter
{
	public function actionDefault(): void
	{
		$this->link(':Target:shown');
	}
}

PHP;
	}

	private static function target(string $startup): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class TargetPresenter extends Presenter
{
	protected function startup(): void
	{
		parent::startup();
		$startup
	}
}

PHP;
	}

}
