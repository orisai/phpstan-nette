<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;

final class FormFiller
{

	private Container $kept;

	public static function fill(Container $form): void
	{
		$form->setDefaults([]);
	}

	public static function retry(Container $form, int $times): void
	{
		$form->setDefaults([]);
		if ($times > 0) {
			self::retry($form, $times - 1);
		}
	}

	public static function fillDeep(OrderControl $control): void
	{
		self::fill($control['form']);
	}

	public static function look(Container $form): string
	{
		return $form->getName() ?? '';
	}

	public function keep(Container $form): void
	{
		$this->kept = $form;
	}

	public static function disable(IContainer $form): void
	{
		$note = $form['note'];
		$note->setDisabled();
	}

	/**
	 * @param list<Container> $others
	 */
	public static function fillOthers(Container $form, array $others): string
	{
		array_map(static function (Container $form): void {
			$form->setDefaults([]);
		}, $others);

		return $form->getName() ?? '';
	}

	public static function fillOther(Container $form): string
	{
		array_map(static fn (Container $form) => $form->setDefaults([]), [new Container()]);

		return $form->getName() ?? '';
	}

	public static function fillLater(Container $form): void
	{
		$fill = static function () use ($form): void {
			$form->setDefaults([]);
		};
		$fill();
	}

}
