<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

final class PrecisionApiInput
{

	/**
	 * @param array<mixed> $data
	 */
	public function __construct(array $data)
	{
	}

	public function field(string $name): self
	{
		return $this;
	}

	public function validateInteger(): void
	{
	}

}
