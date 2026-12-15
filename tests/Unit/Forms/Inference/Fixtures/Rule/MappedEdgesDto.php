<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use DateTimeImmutable;
use Nette\Utils\ArrayHash;

final class MappedEdgesDto
{

	public string $name = '';

	public ?DateTimeImmutable $when = null;

	public string $hidden = '';

	public ?ArrayHash $address = null;

}
