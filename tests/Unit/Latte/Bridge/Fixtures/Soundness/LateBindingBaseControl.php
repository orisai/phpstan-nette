<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
abstract class LateBindingBaseControl extends Control
{

	public function render(): void
	{
		$this->template->label = static::label();
		$this->template->render(__DIR__ . '/t.latte');
	}

	protected static function label(): ?string
	{
		return null;
	}

}
