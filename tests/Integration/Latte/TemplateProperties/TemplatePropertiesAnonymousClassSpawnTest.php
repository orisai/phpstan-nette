<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// The files the template-property judge reads outside the render paths may declare anonymous classes, whose nodes from
// PHPStan's rich parser carry no namespaced name: a test file in a library (projectType open, test code counts) and a
// first-party file in a project.
final class TemplatePropertiesAnonymousClassSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	/**
	 * @dataProvider provideProjectTypes
	 */
	public function testAnonymousClassesInFilesReadOutsideTheRenderPaths(string $projectType): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'template-properties-anonymous-' . $projectType,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'projectType' => $projectType,
					'orisai.trace.testPaths' => [$paths[0] . '/tests'],
					'fileExtensions' => ['php', 'latte'],
				],
			)->getConfigPath(),
		);
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$run = $scenario->settle();
			self::assertSame(
				'HeadlineControl.php:13 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' HeadlineTemplate::$headline is not assigned on any render path of HeadlineControl.',
				$run->getErrorText(),
			);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideProjectTypes(): iterable
	{
		yield 'project' => ['closed'];
		yield 'library' => ['open'];
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		return [
			'HeadlineControl.php' => self::php('Nette\\Application\\UI\\Control', <<<'PHP'
/**
 * @property-read HeadlineTemplate $template
 */
final class HeadlineControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/headline.latte');
	}

}
PHP),
			'HeadlineTemplate.php' => self::php('Nette\\Bridges\\ApplicationLatte\\Template', <<<'PHP'
final class HeadlineTemplate extends Template
{

	public string $headline;

}
PHP),
			'HostPresenter.php' => self::php('Nette\\Application\\UI\\Presenter', <<<'PHP'
final class HostPresenter extends Presenter
{

	protected function createComponentHeadline(): HeadlineControl
	{
		return new HeadlineControl();
	}

}
PHP),
			'HeadlineReader.php' => self::php(null, <<<'PHP'
final class HeadlineReader
{

	public function read(HeadlineTemplate $template): string
	{
		$formatter = new class {

			public function format(string $value): string
			{
				return $value;
			}

		};

		return $formatter->format($template->headline);
	}

}
PHP),
			'tests/HeadlineControlTest.php' => self::php('Nette\\Application\\UI\\Presenter', <<<'PHP'
final class HeadlineControlTest
{

	public function testRender(): void
	{
		$presenter = new class extends Presenter {

		};
		$control = new HeadlineControl();
		$presenter->addComponent($control, 'headline');
		$control->render();
	}

}
PHP),
			'headline.latte' => "ok\n",
		];
	}

	private static function php(?string $import, string $body): string
	{
		return "<?php declare(strict_types = 1);\n\n" . ($import === null ? '' : 'use ' . $import . ";\n\n") . $body . "\n";
	}

}
