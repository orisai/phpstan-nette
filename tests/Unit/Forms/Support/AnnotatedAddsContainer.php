<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

final class AnnotatedAddsContainer extends Container
{

	/** @orisai-nette-form-adds $name */
	public function addSingleLine(string $name): TextInput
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

	/**
	 * @orisai-nette-form-adds $first Nette\Forms\Controls\TextInput
	 * @orisai-nette-form-adds $second \Nette\Forms\Controls\SelectBox
	 */
	public function addPair(string $first, string $second): void
	{
		$this->addText($first);
		$this->addSelect($second);
	}

	/** @orisai-nette-form-adds $name */
	public function addUndeclaredReturn(string $name)
	{
		return $this->addText($name);
	}

	/**
	 * A tag whose name only STARTS with the adds tag is a different tag.
	 *
	 * @orisai-nette-form-adds-later $name
	 */
	public function addLookalike(string $name): TextInput
	{
		return $this->addText($name);
	}

	public function addUntagged(string $name): TextInput
	{
		return $this->addText($name);
	}

}
