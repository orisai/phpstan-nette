<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class OneLinePathControl extends Control
{

	public function render(): void
	{
		$this->template->setFile($this->templateFile());
		$this->template->render();
	}

	protected function templateFile(): string { return __DIR__ . '/own.latte'; } } final class OneLinePathDecoy { protected function templateFile(): string { return __DIR__ . '/decoy.latte'; } }
