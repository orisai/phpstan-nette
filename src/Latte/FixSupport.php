<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte;

use PHPStan\Analyser\Scope;

/** Tells a rule with fixNode() whether the analysed file can take a fix; a compiled template cannot. */
final class FixSupport
{

	private function __construct()
	{
	}

	public static function supportsFixes(Scope $scope): bool
	{
		return !TemplatePath::is($scope->getFile());
	}

}
