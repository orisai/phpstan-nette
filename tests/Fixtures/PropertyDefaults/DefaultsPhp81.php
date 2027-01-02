<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults;

use stdClass;

final class DefaultsPhp81
{

	public Kind $case = Kind::Small;

	public Kind|null $caseConstant = Kind::DEFAULT;

	public string $enumConstant = Kind::TEXT;

	/** @var array<string, Kind> */
	public array $cases = ['small' => Kind::Small];

	public function __construct(
		public stdClass $promoted = new stdClass(),
		public int $promotedScalar = 1,
		public readonly string $promotedReadOnly = 'a',
	)
	{
	}

}
