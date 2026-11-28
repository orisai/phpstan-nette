<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;
use function Tests\OriPhpstan\Nette\Doubles\Forms\t;

// A control made required with a message a translation function returns, as unconditionally as with a literal one;
// one made required only under a condition stays nullable.

final class MRequiredMessageCall extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('display', t('Display'), self::options())
			->setPrompt(t('-- choose --'))
			->setRequired(t('Choose the display'));
		$form->addText('name')
			->setRequired(t('Fill in the name'));
		$form->addCheckbox('extra');
		$form->addSelect('rows', t('Rows'), [0 => 'a', 2 => 'b'])
			->setPrompt(t('-- choose --'))
			->addConditionOn($form['extra'], $form::Equal, true)
			->setRequired(t('Choose the rows'));
		$form->onSuccess[] = [$this, 'onSuccess'];

		return $form;
	}

	/**
	 * @return array<int, string>
	 */
	private static function options(): array
	{
		return [1 => 'one'];
	}

	public function onSuccess(Form $form): void
	{
		$values = $form->values;
		dumpType($values->display); // => int|non-empty-string
		dumpType($values->name); // => non-empty-string
		dumpType($values->rows); // => 0|2|null
	}

}
