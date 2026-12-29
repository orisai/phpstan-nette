<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * Group I: a class other than the builder adds a field through a component access, and only the fold recording that
 * file re-analyses the consumer.
 */
final class ExternalMutationInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testBodyEditInTheClassMutatingTheForm(): void
	{
		$this->assertScenario(
			'i1-external-mutation-body',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'MutatingPresenter.php',
						$this->mutatingSource("\t\t\$control['form']->addCheckbox('extra');\n"),
					),
					'expect' => [$this->dump('own: string, extra: bool|null')],
					'reanalysed' => ['MutatedControl.php', 'MutatingPresenter.php'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'MutatingPresenter.php',
						$this->mutatingSource(''),
					),
					'expect' => [$this->dump('own: string')],
				],
			],
			null,
			[$this->dump('own: string, extra: string|null')],
		);
	}

	public function testEditsOfTheClassMutatingTheFormOfAnAbstractBaseAndOfTheBase(): void
	{
		$seeded = $this->dump('own: string, extra: string|null');
		$subclass = fn (string $shape): string => $this->valuesDump(10, $shape, 'RowsControl.php');
		$this->assertScenario(
			'i1-external-mutation-of-an-abstract-base',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'RowsPresenter.php',
						$this->rowsPresenterSource("\t\t\$this['list']['rows']->addCheckbox('late');\n"),
					),
					'expect' => [$seeded, $subclass('row: string, late: bool|null')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'RowsPresenter.php',
						$this->rowsPresenterSource(''),
					),
					'expect' => [$seeded, $subclass('row: string')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'RowsPresenter.php',
						$this->rowsPresenterSource(),
					),
					'expect' => [$seeded, $subclass('row: string, late: string|null')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'BaseControl.php',
						$this->baseSource('\Nette\Forms\Container'),
					),
					'expect' => [$seeded, $subclass('row: string, late: string|null')],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('BaseControl.php', $this->baseSource());
				$scenario->write('BaseFactory.php', $this->baseFactorySource());
				$scenario->write('RowsControl.php', $this->rowsSource());
				$scenario->write('RowsPresenter.php', $this->rowsPresenterSource());
			},
			[$seeded, $subclass('row: string, late: string|null')],
		);
	}

	public function testEditOfTheScopeTagsOfTheParentClass(): void
	{
		$seeded = $this->dump('own: string, extra: string|null');
		$closed = fn (string $shape): string => $this->valuesDump(11, $shape, 'ReaderPresenter.php');
		$this->assertScenario(
			'i1-scope-tags-of-a-parent-class',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ClosedBase.php',
						$this->closedBaseSource(
							'parent add closed-extra \Nette\Forms\Controls\TextInput',
						),
					),
					'expect' => [$seeded, $closed('own: string, extra: string|null')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ClosedBase.php',
						$this->closedBaseSource('parent write closed'),
					),
					'expect' => [$seeded, $closed('own: string')],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('ClosedBase.php', $this->closedBaseSource('parent write closed'));
				$scenario->write('ClosedControl.php', $this->closedSource());
				$scenario->write('ReaderPresenter.php', $this->readerSource());
			},
			[$seeded, $closed('own: string')],
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('MutatedControl.php', $this->mutatedSource());
		$scenario->write('MutatingPresenter.php', $this->mutatingSource());
	}

	private function dump(string $shape): string
	{
		return $this->valuesDump(10, $shape, 'MutatedControl.php');
	}

	private function closedBaseSource(string $allowed): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/** @orisai-nette-component-scope $allowed */
abstract class ClosedBase extends \Nette\Application\UI\Control
{

	abstract protected function createComponentClosed(): \Nette\Application\UI\Form;

}

PHP;
	}

	private function closedSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-scope parent read closed */
final class ClosedControl extends ClosedBase
{

	protected function createComponentClosed(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('own');

		return $form;
	}

}

PHP;
	}

	private function readerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ReaderPresenter extends \Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$control = new ClosedControl();
		dumpFormValues($control['closed']);
	}

}

PHP;
	}

	private function baseSource(string $form = '\Nette\Application\UI\Form'): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ abstract class BaseControl extends \Nette\Application\UI\Control
{

	abstract protected function createComponentRows(): $form;

}

PHP;
	}

	private function baseFactorySource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

interface BaseFactory
{

	public function create(): BaseControl;

}

PHP;
	}

	private function rowsSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

/** @orisai-nette-component-generic */ final class RowsControl extends BaseControl
{

	public function probe(): void
	{
		dumpFormValues($this['rows']);
	}

	protected function createComponentRows(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('row');

		return $form;
	}

}

PHP;
	}

	private function rowsPresenterSource(string $body = "\t\t\$this['list']['rows']->addText('late');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class RowsPresenter extends \Nette\Application\UI\Presenter
{

	private BaseFactory \$lists;

	public function __construct(BaseFactory \$lists)
	{
		parent::__construct();
		\$this->lists = \$lists;
	}

	public function actionEdit(): void
	{
$body
	}

	protected function createComponentList(): BaseControl
	{
		return \$this->lists->create();
	}

}

PHP;
	}

	private function mutatedSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

/** @orisai-nette-component-generic */ final class MutatedControl extends \Nette\Application\UI\Control
{

	public function probe(): void
	{
		dumpFormValues($this['form']);
	}

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('own');

		return $form;
	}

}

PHP;
	}

	private function mutatingSource(string $body = "\t\t\$control['form']->addText('extra');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class MutatingPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentCtrl(): MutatedControl
	{
		\$control = new MutatedControl();
$body
		return \$control;
	}

}

PHP;
	}

}
