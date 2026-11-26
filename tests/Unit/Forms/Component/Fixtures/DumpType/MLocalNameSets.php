<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;
use function rand;
use function settype;

/**
 * Names held in locals: every write of the local gives a literal name, so an add holds one of them; a write of another
 * kind leaves the name unknown.
 */
final class MLocalNameSets extends Control
{

	private const PREFIX = 'meta_';

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$single = 'single';
		$form->addText($single);
		$joined = self::PREFIX . 'joined';
		$form->addText($joined);
		$either = 'first';
		if (rand(0, 1) === 1) {
			$either = 'second';
		}

		$form->addText($either);
		foreach (['looped', 'twice'] as $looped) {
			$form->addText($looped);
		}

		return $form;
	}

	protected function createComponentWritten(): AppForm
	{
		$form = new AppForm();
		$form->addText('kept');
		$typed = 'typed';
		settype($typed, 'string');
		$form->addText($typed);

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{single: string, meta_joined: string, first: string|null, second: string|null, looped: string|null, twice: string|null}
		dumpType($this['written']->getValues()); // => Nette\Utils\ArrayHash{kept: string, typed: string}
	}

}
