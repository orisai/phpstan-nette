<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\NativeTypes;

/**
 * The value the class or the field of a control gives is its type only.
 */
final class ControlValueSpawnTest extends NativeTypesSpawnTestCase
{

	public function testTypes(): void
	{
		$this->assertTracedTypeIsNotNative(
			<<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Forms\Controls\Checkbox;

final class Code
{

	/** @return list<mixed> */
	public function read(Checkbox $box): array
	{
		$form = new Form();
		$form->addCheckbox('agreed');

		return [$form['agreed']->getValue(), $box->getValue()];
	}

}

PHP,
			[
				'$form[\'agreed\']->getValue()' => 'bool',
				'$box->getValue()' => 'bool',
			],
		);
	}

}
