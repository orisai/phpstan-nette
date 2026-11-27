<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Tracing\Model\FileBodyModels;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function var_export;

// A model registered as a tagged service replaces the body of the method it models: the trace runs the model with the
// standing of the body it replaces (a first-party method's: what it leaves out is certainly missing, owner's ruling of
// 2026-11-27), the add index reads the model and not the replaced body, an edit of the model reaches a run with the
// stores kept as a run with every store deleted reports it, and orisai.nette.tracing.traceModelledBodies traces the
// body in full again.
final class BodyModelSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const REAL = 'ModelHost.php:10 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'real' does not exist on ModelBox.";

	private const MODELLED = 'ModelHost.php:11 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'modelled' does not exist on ModelBox.";

	private bool $full = false;

	private string $model = '';

	public function testTheModelReplacesTheBodyAndAnEditOfItReachesEveryRun(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'body-model',
			fn (array $paths, string $tmpDir): string => $this->config(
				IsolatedPhpstanConfig::create(self::CONFIG, $paths, $tmpDir)->getConfigPath(),
				$tmpDir,
			),
		);
		$this->model = $scenario->getScratchDir() . '/models/ModelMaker.php';
		$model = $this->model;

		try {
			FileSystem::write($model, self::model("\t\t\$box['modelled'] = new ModelLeaf();\n"));
			$scenario->write('ModelLeaves.php', self::leaves());
			$scenario->write('ModelMaker.php', self::maker());
			$scenario->write('ModelHost.php', self::host());
			self::assertSame(self::REAL, $scenario->settle()->getErrorText());

			FileSystem::write(
				$model,
				self::model("\t\t\$box['modelled'] = new ModelLeaf();\n\t\t\$box['real'] = new ModelLeaf();\n"),
			);
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->pristine()->getErrorText());

			$this->full = true;
			$traced = $scenario->settle();
			$tracedCold = $scenario->cold();
			$tracedPristine = $scenario->pristine();
			self::assertSame(self::MODELLED, $traced->getErrorText());
			self::assertSame(self::MODELLED, $tracedCold->getErrorText());
			self::assertSame(self::MODELLED, $tracedPristine->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private function config(string $config, string $tmpDir): string
	{
		$wrapper = $tmpDir . '/body-model-wrapper.neon';
		FileSystem::write(
			$wrapper,
			"includes:\n\t- " . $config . "\n\nparameters:\n\treportUnmatchedIgnoredErrors: false\n\torisai:\n\t\tnette:\n"
				. "\t\t\ttracing:\n\t\t\t\ttraceModelledBodies: " . var_export(
					$this->full,
					true,
				) . "\n\nservices:\n\t-\n"
				. "\t\tclass: " . FileBodyModels::class . "\n\t\targuments:\n\t\t\tfiles:\n\t\t\t\tModelMaker: '"
				. $this->model . "'\n\t\ttags:\n\t\t\t- orisai.nette.tracing.bodyModels\n",
		);

		return $wrapper;
	}

	private static function leaves(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class ModelLeaf extends Control
{

}

final class ModelBox extends Control
{

}

PHP;
	}

	private static function maker(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ModelMaker
{

	public function create(): ModelBox
	{
		$box = new ModelBox();
		$box['real'] = new ModelLeaf();

		return $box;
	}

}

PHP;
	}

	private static function model(string $adds): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ModelMakerModel
{

	public function create(): ModelBox
	{
		\$box = new ModelBox();
$adds
		return \$box;
	}

}

PHP;
	}

	private static function host(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class ModelHost extends Control
{

	public function render(): void
	{
		$this['box']['real']->getName();
		$this['box']['modelled']->getName();
	}

	protected function createComponentBox(): ModelBox
	{
		return (new ModelMaker())->create();
	}

}

PHP;
	}

}
