<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

trait AbstractLabel
{

	/** @test-label yellow */
	abstract public function fromTrait(): void;

	/** @test-label yellow */
	public function concreteTrait(): void
	{
	}

}
