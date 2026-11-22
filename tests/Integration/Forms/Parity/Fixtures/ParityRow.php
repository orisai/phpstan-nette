<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

final class ParityRow
{

	public int $count = 5;

	public string $unknown = 'x';

	private string $hidden = 'h';

	public function hidden(): string
	{
		return $this->hidden;
	}

}
