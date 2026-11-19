<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ReassignedReceiverControl extends Control
{

	public function render(ReassignedFirstFiller $filler): void
	{
		$filler = new ReassignedSecondFiller();
		$filler->fill($this->template);
		$this->template->render(__DIR__ . '/t.latte');
	}

}
