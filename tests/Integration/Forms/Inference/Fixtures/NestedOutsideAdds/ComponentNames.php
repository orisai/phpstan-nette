<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

final class ComponentNames
{

	public const NAMED = 'named';

	public const BOTH = ['first', 'second'];

	public const COUNTS = ['first' => 1, 'second' => 2];

}
