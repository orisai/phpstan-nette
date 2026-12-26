<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\Scope;

/**
 * Tells the scope PHPStan asks for a native type, the type PHP itself guarantees.
 */
final class NativeScope
{

	private function __construct()
	{
	}

	public static function is(Scope $scope): bool
	{
		return $scope instanceof MutatingScope && $scope->nativeTypesPromoted;
	}

}
