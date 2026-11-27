<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/**
 * Kdyby\Replicator\Container::setFactory() replaces the row factory, so the last one called builds the rows.
 */
final class ReplicatorSetFactoryReplacesRowFactory
{

	public bool $flag = false;

	public function replaced(): void
	{
		$form = new ApplicationForm();
		$rep = $form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('first');
		});
		$rep->setFactory(static function (FormContainer $c): void {
			$c->addText('second');
		});
		$rep->setFactory(static function (FormContainer $c): void {
			$c->addInteger('third');
		});

		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{third: int|string|null+validated(int|null)}
	}

	public function replacedOnSomePath(): void
	{
		$form = new ApplicationForm();
		$rep = $form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('first');
		});
		if ($this->flag) {
			$rep->setFactory(static function (FormContainer $c): void {
				$c->addText('second');
			});
		}

		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{first?: string, second?: string, …+unknown(container_reference)}
	}

}
