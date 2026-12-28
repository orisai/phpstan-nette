<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

interface CheckedCatalog extends CheckedParentCatalog
{

	/** @orisai-nette-form-rule-cast scratchRule DateTimeImmutable type:DateTimeInterface */
	public function right(): void;

	/** @orisai-nette-form-rule-cast scratchRule int */
	public function castWithoutSpec(): void;

	/** @orisai-nette-form-rule-cast scratchRule array<int nope */
	public function castMalformed(): void;

	/** @orisai-nette-form-rule-cast scratchRule App\Nope type:array<int */
	public function castUnknown(): void;

	/**
	 * @orisai-nette-form-read-type int|null
	 * @orisai-nette-form-write-spec choice:int
	 */
	public function addButton(): void;

	/**
	 * @orisai-nette-form-read-type int|null
	 * @orisai-nette-form-write-spec nope
	 */
	public function addSubmit(): void;

	/** @orisai-nette-form-write-spec integer */
	public function addImage(): void;

	/**
	 * @orisai-nette-form-read-type int|null
	 * @orisai-nette-form-write-spec integer
	 */
	public function addUndeclared(): void;

	/** @orisai-nette-form-replicator 1 Nette\Forms\Container */
	public function addMultiplier(): void;

	/** @orisai-nette-form-replicator 1 */
	public function addUnnamedMultiplier(): void;

	/** @orisai-nette-form-read-by-arg *=int */
	public function setMode(): void;

	/** @orisai-nette-form-modifier nullable */
	public function optional(): void;

	/** @orisai-nette-form-disabler */
	public function disableAll(): void;

	/** @orisai-nette-form-adds $name */
	public function addTagged(string $name): void;

}
