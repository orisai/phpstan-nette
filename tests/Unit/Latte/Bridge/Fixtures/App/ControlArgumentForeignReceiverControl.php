<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

/**
 * The vendor createTemplate() body reached on another component's instance, which passes that component as the control.
 */
final class ControlArgumentForeignReceiverControl extends Control
{

	private Control $other;

	public function __construct(Control $other)
	{
		$this->other = $other;
	}

	protected function createTemplate(?string $class = null): Template
	{
		return $this->other->createTemplate();
	}

}
