<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes\Fixtures\Classes;

use Nette\Application\UI\Control;

final class IncludingAttachment extends Control
{

	public function render(): void
	{
		$child = new IncludedChild();
		include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
		$child->getPresenter();
	}

	public function renderPlain(): void
	{
		$child = new IncludedChild();
		$child->getPresenter();
	}

	public function renderOther(): void
	{
		$child = new IncludedChild();
		include __DIR__ . '/../parts/child-reader.php'; // include-targets: ../parts/child-reader.php
		$child->getPresenter();
	}

}
