<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Control;
use function assert;

abstract class OutsideTypedBaseControl extends Control
{

	protected function createTemplate(?string $class = null): OutsideTemplate
	{
		$template = parent::createTemplate(OutsideTemplate::class);
		assert($template instanceof OutsideTemplate);

		return $template;
	}

}
