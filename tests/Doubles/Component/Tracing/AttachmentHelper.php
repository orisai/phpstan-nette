<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;

final class AttachmentHelper
{

	public static function attach(IContainer $parent, IComponent $component): void
	{
		$parent->addComponent($component, 'helped');
	}

	public static function inspect(IComponent $component): ?string
	{
		return $component->getName();
	}

}
