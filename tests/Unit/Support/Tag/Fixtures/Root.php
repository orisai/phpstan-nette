<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

class Root
{

	/** @test-label red */
	public function __construct()
	{
	}

	/** @test-label red */
	public function tagged(): void
	{
	}

	/** @test-label two words */
	public function invalid(): void
	{
	}

	/** @test-label red */
	private function hidden(): void
	{
	}

	/** @test-label red */
	public function conflicting(): void
	{
	}

	/** @test-label red */
	public function agreeing(): void
	{
	}

}
