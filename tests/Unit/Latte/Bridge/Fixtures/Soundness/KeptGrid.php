<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Presenter;
use Nette\Utils\Html;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideKeptGrid;

final class KeptGrid extends OutsideKeptGrid
{

	public static function addSignalAction(Presenter $presenter, OutsideKeptGrid $grid, string $signal): void
	{
		$grid->addActionHref($signal, '')
			->setCustomRender(static function (object $item, Html $element) use ($presenter, $signal): Html {
				return $element->href($presenter->link($signal));
			});
	}

	/**
	 * @param mixed $kept
	 */
	public static function addKeptByReference(OutsideKeptGrid $grid, &$kept): void
	{
		$grid->addActionHref('reference', '')
			->setCustomRender(static function () use (&$kept): void {
			});
	}

}
