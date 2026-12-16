<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

final class RefinesContainer extends PlainContainer implements Lockable
{

	use FreezesAll;

	/** @orisai-nette-form-disabler */
	public function freeze(): void
	{
	}

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addRows(string $name, callable $factory): Container
	{
		return new Replicator($factory);
	}

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addCopies(string $name, callable $factory): RowsContainer
	{
		return new RowsContainer();
	}

	/** @orisai-nette-form-disabler */
	public function lock(): void
	{
	}

	/** @orisai-nette-form-disabler */
	public function setOmitted(bool $omitted = true): void
	{
	}

	/** @orisai-nette-form-read-by-arg plain=int */
	public function setMode(string $mode): void
	{
	}

	/** @orisai-nette-form-adds $name Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent\PhoneInput */
	public function addPhone(string $name): TextInput
	{
		return $this[$name] = new PhoneInput();
	}

	/** @orisai-nette-form-disabler */
	public function freezeAll(): void
	{
	}

}
