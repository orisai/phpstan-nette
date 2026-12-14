<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CreationMenu;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function file_exists;

/** createTemplate() picks one of two files by a condition, then assigns what every render needs. */
abstract class CreationMenuBaseControl extends Control
{

	public bool $special = false;

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof Template);
		if ($this->special) {
			$template->setFile(__DIR__ . '/menuSpecial.latte');
		} elseif (file_exists(__DIR__ . '/menuDefault.latte')) {
			$template->setFile(__DIR__ . '/menuDefault.latte');
		}

		$template->items = [];

		return $template;
	}

	public function render(): void
	{
		$this->template->render();
	}

}
