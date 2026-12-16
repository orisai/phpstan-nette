<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A tag added to the parent of the method an override declares re-analyses the files reading the override.
 */
final class InheritedTagInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testATagAddedToTheOverriddenMethod(): void
	{
		$this->assertScenario(
			'inherited-tag',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ModInput.php',
						self::input('/** @orisai-nette-form-modifier nullable */'),
					),
					'expect' => [$this->valuesDump(21, 'name: non-empty-string|null', 'ModConsumer.php')],
					'reanalysed' => ['ModConsumer.php', 'ModInput.php', 'StrictModInput.php'],
				],
			],
			null,
			[$this->valuesDump(21, 'name: string', 'ModConsumer.php')],
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ModInput.php', self::input(''));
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

	private static function input(string $doc): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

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
