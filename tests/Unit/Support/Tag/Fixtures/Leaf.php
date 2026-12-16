<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

final class Leaf extends Middle implements Labelled
{

	use AbstractLabel {
		concreteTrait as private traitBody;
	}

	public function __construct()
	{
		parent::__construct();
	}

	/**
	 * A docblock without the tag.
	 */
	public function tagged(): void
	{
	}

	public function invalid(): void
	{
	}

	public function hidden(): void
	{
	}

	public function conflicting(): void
	{
	}

	public function agreeing(): void
	{
	}

	public function fromInterface(): void
	{
	}

	public function fromTrait(): void
	{
	}

	public function concreteTrait(): void
	{
	}

	/** @test-label black */
	public function own(): void
	{
	}

}
