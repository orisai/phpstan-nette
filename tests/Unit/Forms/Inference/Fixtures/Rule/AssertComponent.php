<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

final class AssertComponent
{

	public function matches(): void
	{
		$form = new AppForm();
		$form->addText('a');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function mismatches(): void
	{
		$form = new AppForm();
		$form->addText('a');
		assertComponent($form, 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{}');
	}

	public function dynamic(string $dynamic): void
	{
		$form = new AppForm();
		assertComponent($form, $dynamic);
	}

	public function matchesInAFileWithCrlf(): void
	{
		$form = new AppForm();
		$form->addText('a');
		assertComponent(
			$form,
			"Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\AppForm{\r\n"
				. "  a: Nette\\Forms\\Controls\\TextInput<bool|float|int|string|Stringable|null, string>,\r\n}",
		);
	}

}
