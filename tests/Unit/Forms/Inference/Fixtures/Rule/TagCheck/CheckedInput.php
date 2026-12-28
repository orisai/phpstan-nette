<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

use Nette\Forms\Controls\TextInput;

final class CheckedInput extends TextInput
{

	public const Mode = 'mode';

	public const Number = 1;

	/** @orisai-nette-form-modifier nullable */
	public function optional(): void
	{
	}

	/** @orisai-nette-form-modifier	required	(tabs around) */
	public function mandatory(): void
	{
	}

	/** @orisai-nette-form-modifier bogus */
	public function bogus(): void
	{
	}

	/** @orisai-nette-form-modifier */
	public function unnamed(): void
	{
	}

	/**
	 * @orisai-nette-form-modifier nullable
	 * @orisai-nette-form-modifier required
	 */
	public function twice(): void
	{
	}

	/** Reads like @orisai-nette-form-modifier bogus does, a mention only. */
	public function mentioned(): void
	{
	}

	/** @orisai-nette-form-read-by-arg plain=int; Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\CheckedInput::Mode=float; *=string; */
	public function setMode(string $mode): void
	{
	}

	/** @orisai-nette-form-read-by-arg App\Nope::Mode=int; Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\CheckedInput::Nope=int; Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\CheckedInput::Number=int; noPair; a=array<int; a=App\Nope */
	public function setBrokenMode(string $mode): void
	{
	}

	/** @orisai-nette-form-read-by-arg */
	public function setNoMode(string $mode): void
	{
	}

	/** @orisai-nette-form-disabler */
	public function disableAll(): void
	{
	}

	/** @orisai-nette-form-rule-cast :integer int integer */
	public function cast(): void
	{
	}

	/** @orisai-nette-form-write-spec text */
	public function spec(): void
	{
	}

	/** @orisai-nette-form-wizard */
	public function wizard(): void
	{
	}

	/** @orisai-nette-form-replicator 0 */
	public function addRows(callable $factory): void
	{
	}

}
