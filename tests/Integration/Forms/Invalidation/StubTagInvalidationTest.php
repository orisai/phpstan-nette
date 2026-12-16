<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A tag a stub file gives the overridden method, added, changed or removed, re-analyses the files reading the override.
 */
final class StubTagInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testAStubTagOfTheOverriddenMethod(): void
	{
		$nullable = $this->valuesDump(21, 'name: non-empty-string|null', 'ModConsumer.php');
		$plain = $this->valuesDump(21, 'name: string', 'ModConsumer.php');
		$this->assertScenario(
			'stub-tag',
			[
				[
					'mutate' => function (InvalidationScenario $scenario): void {
						$scenario->write('input.stub', self::stub('/** @orisai-nette-form-modifier nullable */'));
						$this->setParameter('stubFiles', [$scenario->getSourceDir() . '/input.stub']);
					},
					'expect' => [$nullable],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'input.stub',
						self::stub('/** Untagged. */'),
					),
					'expect' => [$plain],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'input.stub',
						self::stub('/** @orisai-nette-form-modifier nullable */'),
					),
					'expect' => [$nullable],
				],
				[
					'mutate' => function (InvalidationScenario $scenario): void {
						$this->setParameter('stubFiles', []);
						$scenario->delete('input.stub');
					},
					'expect' => [$plain],
				],
			],
			null,
			[$plain],
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ModInput.php', <<<'PHP'
<?php declare(strict_types = 1);

class ModInput extends Nette\Forms\Controls\TextInput
{

	public function loose(): void
	{
	}

}

PHP);
		$scenario->write('StrictModInput.php', <<<'PHP'
<?php declare(strict_types = 1);

final class StrictModInput extends ModInput
{

	public function loose(): void
	{
	}

}

PHP);
		$scenario->write('ModConsumer.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ModConsumer extends \Nette\Application\UI\Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$input = new StrictModInput();
		$form->addComponent($input, 'name');
		$input->loose();

		return $form;
	}

	public function probe(): void
	{
		dumpFormValues($this['form']);
	}

}

PHP);
	}

	private static function stub(string $doc): string
	{
		return <<<PHP
<?php

class ModInput extends Nette\\Forms\\Controls\\TextInput
{

	{$doc}
	public function loose(): void
	{
	}

}

PHP;
	}

}
