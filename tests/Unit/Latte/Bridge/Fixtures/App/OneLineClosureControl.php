<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class OneLineClosureControl extends Control
{

	public function render(): void { $this->fill($this->template); $this->template->render(__DIR__ . '/enclosingFunction.latte'); }

	public function fill(Template $template): void { $label = 'captured'; $fill = static function () use ($template, $label): void { $template->label = $label; }; $fill(); } public function other(): void {}

}
