<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Fixtures;

interface ComposerBodiless
{

	/**
	 * @param mixed $value
	 */
	public static function modelled($value): object;

}
