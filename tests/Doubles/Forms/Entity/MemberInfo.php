<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\Entity;

final class MemberInfo
{

	/**
	 * @return array<int, string>
	 */
	public static function getSnackProductsElectricTypeEnum(): array
	{
		return [
			1 => 'IQOS',
			2 => 'LIL Solis',
			3 => 'Jiné',
		];
	}

}
