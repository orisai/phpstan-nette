<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// The forms the traced shapes answer and the old engine opens for - built by a trait method, a static factory, a helper
// of the parent class, a generated factory's product - each read by a consumer in a file of its own: a body edit of the
// file the trace read re-analyses the consumer and moves its shape, a comment edit re-analyses the edited file only, and
// a warm run equals a cold one at every step.
final class TracedShapeInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testABodyEditOfAFileTheTraceReadMovesTheReader(): void
	{
		$this->assertScenario(
			't1-traced-bodies',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'TracedBuilding.php',
						$this->buildingSource("\t\t\$form->addCheckbox('fromTrait');\n"),
					),
					'expect' => $this->tracedDumps('fromTrait: bool'),
					'reanalysed' => ['TracedBuilding.php', 'TracedConsumer.php', 'TracedOwner.php'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'TracedMaker.php',
						$this->makerSource("\t\t\$form->addCheckbox('fromStatic');\n"),
					),
					'expect' => $this->tracedDumps('fromTrait: bool', 'fromStatic: bool'),
					'reanalysed' => ['TracedConsumer.php', 'TracedMaker.php'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'TracedHelperBase.php',
						$this->helperBaseSource("\t\t\$form->addCheckbox('fromHelper');\n"),
					),
					'expect' => $this->tracedDumps('fromTrait: bool', 'fromStatic: bool', 'fromHelper: bool'),
					'reanalysed' => ['TracedConsumer.php', 'TracedHelperBase.php', 'TracedOwner.php'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'TracedGeneratedForm.php',
						$this->generatedFormSource("\t\t\$this->addCheckbox('fromGenerated');\n"),
					),
					'expect' => $this->tracedDumps(
						'fromTrait: bool',
						'fromStatic: bool',
						'fromHelper: bool',
						'fromGenerated: bool',
					),
					'reanalysed' => ['TracedConsumer.php', 'TracedGeneratedForm.php'],
				],
			],
			null,
			$this->tracedDumps(),
		);
	}

	public function testACommentEditOfAFileTheTraceReadReanalysesThatFileOnly(): void
	{
		$this->assertScenario(
			't2-traced-comment',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'TracedMaker.php',
						$this->makerSource("\t\t// A comment.\n\t\t\$form->addText('fromStatic');\n"),
					),
					'expect' => $this->tracedDumps(),
					'reanalysed' => ['TracedMaker.php'],
				],
			],
			null,
			$this->tracedDumps(),
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('TracedBuilding.php', $this->buildingSource());
		$scenario->write('TracedMaker.php', $this->makerSource());
		$scenario->write('TracedHelperBase.php', $this->helperBaseSource());
		$scenario->write('TracedGeneratedForm.php', $this->generatedFormSource());
		$scenario->write('TracedFormFactory.php', $this->formFactorySourceOfTheTrace());
		$scenario->write('TracedOwner.php', $this->ownerSource());
		$scenario->write('TracedConsumer.php', $this->consumerSource());
	}

	/**
	 * @return list<string>
	 */
	private function tracedDumps(
		string $trait = 'fromTrait: string',
		string $static = 'fromStatic: string',
		string $helper = 'fromHelper: string',
		string $generated = 'fromGenerated: string'
	): array
	{
		return [
			$this->valuesDump(10, $trait, 'TracedConsumer.php'),
			$this->valuesDump(11, $static, 'TracedConsumer.php'),
			$this->valuesDump(12, $helper, 'TracedConsumer.php'),
			$this->valuesDump(13, $generated, 'TracedConsumer.php'),
		];
	}

	private function buildingSource(string $body = "\t\t\$form->addText('fromTrait');\n"): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

trait TracedBuilding
{

	protected function buildInTrait(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();

PHP . $body . <<<'PHP'

		return $form;
	}

}

PHP;
	}

	private function makerSource(string $body = "\t\t\$form->addText('fromStatic');\n"): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class TracedMaker
{

	public static function make(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();

PHP . $body . <<<'PHP'

		return $form;
	}

}

PHP;
	}

	private function helperBaseSource(string $body = "\t\t\$form->addText('fromHelper');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class TracedHelperBase extends \\Nette\\Application\\UI\\Control
{

	public function fill(\\Nette\\Application\\UI\\Form \$form): void
	{
$body	}

}

PHP;
	}

	private function generatedFormSource(string $body = "\t\t\$this->addText('fromGenerated');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class TracedGeneratedForm extends \\Nette\\Application\\UI\\Form
{

	public function __construct()
	{
		parent::__construct();
$body	}

}

PHP;
	}

	private function formFactorySourceOfTheTrace(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

interface TracedFormFactory
{

	public function create(): TracedGeneratedForm;

}

PHP;
	}

	private function ownerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

class TracedOwner extends TracedHelperBase
{

	use TracedBuilding;

	protected TracedFormFactory $generated;

	public function __construct(TracedFormFactory $generated)
	{
		$this->generated = $generated;
	}

	protected function createComponentTraitForm(): \Nette\Application\UI\Form
	{
		return $this->buildInTrait();
	}

	protected function createComponentStaticForm(): \Nette\Application\UI\Form
	{
		return TracedMaker::make();
	}

	protected function createComponentHelperForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$this->fill($form);

		return $form;
	}

	protected function createComponentGeneratedForm(): TracedGeneratedForm
	{
		return $this->generated->create();
	}

}

PHP;
	}

	private function consumerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class TracedConsumer extends TracedOwner
{

	public function probe(): void
	{
		dumpFormValues($this['traitForm']);
		dumpFormValues($this['staticForm']);
		dumpFormValues($this['helperForm']);
		dumpFormValues($this['generatedForm']);
	}

}

PHP;
	}

}
