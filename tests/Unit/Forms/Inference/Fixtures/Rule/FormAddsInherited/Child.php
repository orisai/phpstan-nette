<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsInherited;

use Nette\Forms\Container;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\TextInput;

/**
 * The inherited tag that does not fit the override is reported here; the one invalid where written only there.
 */
final class Child extends Base
{

	public function addField(string $name): SelectBox
	{
		return $this->addSelect($name);
	}

	public function addBroken(string $name): TextInput
	{
		return $this->addText($name);
	}

	public static function addStatic(Container $container, string $name): TextInput
	{
		return $container->addText($name);
	}

}
