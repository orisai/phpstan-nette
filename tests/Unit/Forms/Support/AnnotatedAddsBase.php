<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

class AnnotatedAddsBase extends Container
{

	/** @orisai-nette-form-adds $name */
	public function addPlain(string $name): TextInput
	{
		return $this->addText($name);
	}

	/**
	 * @orisai-nette-form-adds $name Nette\Forms\Controls\TextArea
	 */
	public function addSecondParameter(string $label, string $name): void
	{
		$this->addTextArea($name)->setCaption($label);
	}

}
