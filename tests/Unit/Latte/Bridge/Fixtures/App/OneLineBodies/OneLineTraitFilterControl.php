<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class OneLineTraitFilterControl extends Control
{

	use OneLineFilterTrait;

	public function render(): void
	{
		$this->template->addFilter('own', [$this, 'own']);
		$this->template->render(__DIR__ . '/empty.latte');
	}

}
