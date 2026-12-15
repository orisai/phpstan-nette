<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class EnclosingFunctionControl extends Control
{

	public function render(): void
	{
		fillLabel($this->template);
		$this->template->render(__DIR__ . '/enclosingFunction.latte');
	}

}

function fillLabel(Template $template): void
{
	$label = 'from the function';
	$fill = static function () use ($template, $label): void {
		$template->label = $label;
	};
	$fill();
}
