<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

final class MappedDtoEnumConstructor
{

	public function __construct(public MappedEnumKind $kind, public ?MappedEnumNumber $number = null)
	{
	}

}
