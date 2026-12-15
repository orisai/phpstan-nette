<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component;

use Nette\Application\UI\Presenter;

final class OverriddenFormatPresenter extends Presenter
{

	public static function formatActionMethod(string $action): string
	{
		return 'do' . $action;
	}

	public function actionDefault(): int
	{
		return 1;
	}

}
