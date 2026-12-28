<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

interface CheckedInterface
{

	/** @orisai-nette-form-modifier nullable */
	public function optional(): void;

	/** @orisai-nette-form-read-by-arg *=int */
	public function setMode(string $mode): void;

	/** @orisai-nette-form-disabler */
	public function disableAll(): void;

	/** @orisai-nette-form-replicator 1 */
	public function addRows(string $name, callable $factory);

	/** @orisai-nette-form-rule-cast :integer int integer */
	public function cast(): void;

	/** @orisai-nette-form-modifier bogus */
	public function bogus(): void;

}
