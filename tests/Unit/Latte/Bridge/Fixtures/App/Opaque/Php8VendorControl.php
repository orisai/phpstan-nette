<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Opaque;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsidePhp8Filler;

/**
 * @property-read Template $template
 */
final class Php8VendorControl extends Control
{

	public function render(): void
	{
		(new OutsidePhp8Filler('x'))->fill($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

}
