<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\Testing\assertType;

final class PrecisionSwitches extends Control
{

	private const NULLABLE = true;

	/** @var bool */
	public $flag = false;

	public function nullableByALocalLiteral(): void
	{
		$form = new ApplicationForm();
		$off = false;
		$on = true;
		$form->addText('a')->setNullable($off);
		$form->addText('b')->setNullable($on);
		$form->addText('c')->setNullable(self::NULLABLE && $on);
		assertType('array{a: string, b: non-empty-string|null, c: non-empty-string|null}', $form->getValues('array'));
	}

	public function closureBodyFlags(): void
	{
		$form = new ApplicationForm();
		$nullable = false;
		$form->addText('a')->setNullable($nullable);
		(function () use (&$form): void {
			$disabled = true;
			$form->addText('b')->setDisabled($disabled);
		})();
		$late = true;
		$cb = function () use (&$form, $late): void {
			$form->addText('c')->setNullable($late);
		};
		$late = false;
		$cb();
		assertType('Nette\\Utils\\ArrayHash{a: string, c: non-empty-string|null}', $form->getValues());
	}

	public function aDisabledOnlyControl(): void
	{
		$form = new ApplicationForm();
		(function () use (&$form): void {
			$disabled = true;
			$form->addText('b')->setDisabled($disabled);
		})();
		assertType('Nette\\Utils\\ArrayHash{}', $form->getValues());
	}

	public function aNullableFlagOfUnknownValueStaysUnknown(bool $flag): void
	{
		$form = new ApplicationForm();
		$form->addText('a')->setNullable($flag);
		assertType('array{a: string|null}', $form->getValues('array'));
	}

	protected function createComponentRequired(): ApplicationForm
	{
		$form = new ApplicationForm();
		$off = false;
		$on = true;
		$form->addText('a')->setRequired($off);
		$form->addText('b')->setRequired($on);
		$form->addText('c')->setRequired($this->flag);
		$form->onSuccess[] = static function (ApplicationForm $form, array $values): void {
			assertType('array{a: string, b: non-empty-string, c: string}', $values);
		};

		return $form;
	}

	protected function createComponentNullsafe(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a')?->setRequired();
		$form->addText('b');
		$form->getComponent('b', false)?->setRequired();
		if ($this->flag) {
			$form->addText('c');
		}

		$form->getComponent('c', false)?->setRequired();
		$form->onSuccess[] = static function (ApplicationForm $form, array $values): void {
			assertType('array{a: non-empty-string, b: non-empty-string, c?: string}', $values);
		};

		return $form;
	}

}
