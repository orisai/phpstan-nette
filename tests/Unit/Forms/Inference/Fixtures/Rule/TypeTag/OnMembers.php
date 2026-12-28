<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag;

/**
 * Uses @orisai-nette-form-read-type on its members.
 */
class OnMembers extends \Nette\Forms\Controls\BaseControl
{

	/** @orisai-nette-form-read-type int */
	public const Constant = 1;

	/** @orisai-nette-form-write-type int */
	public int $property = 1;

	/** @orisai-nette-form-read-type int */
	public function method(): void
	{
	}

	/** @orisai-nette-form-choice single int */
	public function other(): void
	{
	}

}
