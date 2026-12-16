<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsInherited;

use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

class Base extends RawForm
{

	/** @orisai-nette-form-adds $name Nette\Forms\Controls\TextInput */
	public function addField(string $name): BaseControl
	{
		return $this->addText($name);
	}

	/** @orisai-nette-form-adds $missing */
	public function addBroken(string $name): TextInput
	{
		return $this->addText($name);
	}

	/** @orisai-nette-form-adds $name */
	public static function addStatic(Container $container, string $name): TextInput
	{
		return $container->addText($name);
	}

}
