<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

interface Labelled
{

	/** @test-label blue */
	public function conflicting(): void;

	/** @test-label red */
	public function agreeing(): void;

	/** @test-label green */
	public function fromInterface(): void;

}
