<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use OriPhpstan\Nette\Forms\Catalog\ControlValueResolution;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\NullType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class CatalogTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private function precise(?Type $type): string
	{
		self::assertNotNull($type);

		return $type->describe(VerbosityLevel::precise());
	}

	public function testApplyNullableWidensValueKind(): void
	{
		$applied = ControlValueResolution::applyNullable(
			new ControlValueResolution(ControlValueResolution::KIND_VALUE, new StringType()),
		);
		self::assertSame(ControlValueResolution::KIND_VALUE, $applied->getKind());
		self::assertSame(
			$this->precise(TypeCombinator::union(
				TypeCombinator::intersect(new StringType(), new AccessoryNonEmptyStringType()),
				new NullType(),
			)),
			$this->precise($applied->getValueType()),
		);

		$alreadyNullable = new ControlValueResolution(
			ControlValueResolution::KIND_VALUE,
			TypeCombinator::union(new StringType(), new NullType()),
		);
		$idempotent = ControlValueResolution::applyNullable($alreadyNullable);
		self::assertSame(
			$this->precise(TypeCombinator::union(new StringType(), new NullType())),
			$this->precise($idempotent->getValueType()),
		);
	}

	public function testApplyNullableLeavesNonValueUnchanged(): void
	{
		$omitted = new ControlValueResolution(ControlValueResolution::KIND_OMITTED, null);
		self::assertSame($omitted, ControlValueResolution::applyNullable($omitted));
	}

}
