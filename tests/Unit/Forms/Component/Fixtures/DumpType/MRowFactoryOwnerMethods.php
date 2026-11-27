<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Closure;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\RowFiller;
use function PHPStan\dumpType;

final class MRowFactoryOwnerMethods extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('byArray', [$this, 'fillRow']);
		$form->addDynamic('byFromCallable', Closure::fromCallable([$this, 'fillRow']));
		$form->addDynamic('byInvokable', new RowFiller());
		$box = $form->addContainer('box');
		$box->addDynamic('items', function (FormContainer $row) use ($box): void {
			$row->addHidden('id');
			$this->addLanguageInputs($row);
			foreach ($box['items']->getContainers() as $other) {
				$other['id']->getValue();
			}
		});

		return $form;
	}

	public function fillRow(FormContainer $row): void
	{
		$row->addText('x');
	}

	private function addLanguageInputs(Container $container, bool $multiline = false): void
	{
		if ($multiline) {
			$container->addTextArea('text_cz');
			$container->addTextArea('text_en');
		} else {
			$container->addText('text_cz');
			$container->addText('text_en');
		}

		$container['text_cz']->setRequired();
	}

	public function rows(int $i): void
	{
		dumpType($this['form']['byArray'][$i]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		dumpType($this['form']['byFromCallable'][$i]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		dumpType($this['form']['byInvokable'][$i]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{invoked: string}
		dumpType($this['form']['box']['items'][$i]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{id: string|null, text_cz: string, text_en: string}
	}

	public function values(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{box: Nette\Utils\ArrayHash{items: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{id: string|null, text_cz: string, text_en: string}>}, byArray: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{x: string}>, byFromCallable: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{x: string}>, byInvokable: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{invoked: string}>}
	}

}
