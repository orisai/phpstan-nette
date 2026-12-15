<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Controls\BaseControl;

/**
 * @orisai-nette-form-read-type 'a'|'b'|'c'
 * @orisai-nette-form-write-type 'a'|'b'|'c'
 */
final class AnnotatedCustomControl extends BaseControl
{

	/** @orisai-nette-form-modifier nullable */
	public function asNullable(): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier required */
	public function asRequired(): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier bogus */
	public function unknownEffect(): self
	{
		return $this;
	}

	/**
	 * @orisai-nette-form-read-by-arg plain=int; Tests\OriPhpstan\Nette\Unit\Forms\Support\MissingClass::X=float; Tests\OriPhpstan\Nette\Unit\Forms\Support\AnnotatedCustomControl::Missing=bool; noPair; *=string
	 */
	public function setMode(string $mode): self
	{
		return $this;
	}

	public function untagged(): self
	{
		return $this;
	}

}
