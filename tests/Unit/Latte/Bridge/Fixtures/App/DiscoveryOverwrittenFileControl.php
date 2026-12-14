<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;

/** A file every path overwrites before the render is no file the control renders; a file one branch keeps is. */
final class DiscoveryOverwrittenFileControl extends Control
{

	public bool $table = false;

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/discoveryOverwritten.latte');
		$this->template->setFile(__DIR__ . '/discoveryTwoTemplateTable.latte');
		$this->template->render();
	}

	public function renderBranch(): void
	{
		$this->template->setFile(__DIR__ . '/discoveryTwoTemplatePrimary.latte');
		if ($this->table) {
			$this->template->setFile(__DIR__ . '/discoveryBranch.latte');
		}

		$this->template->render();
	}

}
