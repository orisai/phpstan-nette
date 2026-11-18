<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class MagicControl extends Control
{

	public function renderConverted(): void
	{
		$holder = new StringableHolder($this->template);
		$string = (string) $holder;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderKept(): void
	{
		$holder = new StringableHolder($this->template);
		$this->template->render(__DIR__ . '/t.latte');
	}

}
