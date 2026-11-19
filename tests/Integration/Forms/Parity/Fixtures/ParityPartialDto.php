<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

final class ParityPartialDto
{

	public int $kept;

	public int $omitted;

	public int $disabled;

	public int $outOfScope;

	public string $absent;

	public ?int $defaulted = null;

}
