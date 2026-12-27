<?php declare(strict_types = 1);

class Holder
{

	public const Made = AbsentHeld::Made;

	public const Value = AbsentHeldValue::Value;

	public static function result(): AbsentResult
	{
		return new AbsentResult();
	}

}
