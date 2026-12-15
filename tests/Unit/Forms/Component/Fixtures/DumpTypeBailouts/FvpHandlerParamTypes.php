<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * @extends ArrayHash<mixed>
 */
final class FvpValues extends ArrayHash
{

}

final class FvpHandlerParamTypes extends Control
{

	public function build(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$form->onSuccess[] = static function (AppForm $form, FvpValues $values): void {
			dumpType($values); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\FvpValues{name: string}
		};
		$form->onSuccess[] = static function (AppForm $form, ?ArrayHash $values): void {
			dumpType($values); // => Nette\Utils\ArrayHash{name: string}
		};
		$form->onSuccess[] = static function (AppForm $form, ArrayHash $values): void {
			$name = 'values';
			dumpType($$name); // => Nette\Utils\ArrayHash
		};

		return $form;
	}

}
