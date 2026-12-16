<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use PHPStan\TrinaryLogic;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;

/**
 * A replicator whose rows are not known: an integer offset is a row it creates on demand.
 */
final class ReplicatorObjectType extends ObjectType
{

	public function hasOffsetValueType(Type $offsetType): TrinaryLogic
	{
		return $offsetType->isInteger()->or(parent::hasOffsetValueType($offsetType));
	}

	public function equals(Type $type): bool
	{
		return $type instanceof self && parent::equals($type);
	}

	public function describe(VerbosityLevel $level): string
	{
		return $level->isCache() ? parent::describe($level) . '<rows>' : parent::describe($level);
	}

}
