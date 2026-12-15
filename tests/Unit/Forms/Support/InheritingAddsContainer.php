<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Controls\TextInput;

final class InheritingAddsContainer extends AnnotatedAddsBase
{

	/**
	 * A plain field.
	 */
	public function addPlain(string $field): TextInput
	{
		return $this->addText($field);
	}

	public function addSecondParameter(string $caption, string $key): void
	{
		$this->addTextArea($key)->setCaption($caption);
	}

}
