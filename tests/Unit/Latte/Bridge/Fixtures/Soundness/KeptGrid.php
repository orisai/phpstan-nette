<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Presenter;
use Nette\Utils\Html;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideKeptGrid;
use function is_callable;

final class KeptGrid extends OutsideKeptGrid
{

	/**
	 * @param bool|callable $condition
	 */
	public static function addSignalAction(Presenter $presenter, OutsideKeptGrid $grid, string $signal, $condition = true): void
	{
		$render = function ($item, Html $el) use ($condition, $presenter, $signal) {
				if (is_callable($condition)) {
					$condition = $condition($item);
				}

				if ($condition) {
					$el->addAttributes(['href' => $presenter->link($signal, ['id' => $item['id']])]);

					return $el;
				}

				return null;
		};
		$act = $grid->addActionHref($signal, '')->setCustomRender($render);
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
