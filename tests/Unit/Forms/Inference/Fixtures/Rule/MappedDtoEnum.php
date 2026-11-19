<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

final class MappedDtoEnum
{

	public ?MappedEnumKind $kind = null;

	public ?MappedEnumNumber $number = null;

}
