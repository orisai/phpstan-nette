<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

use Latte\Compiler;
use Latte\Macros\MacroSet;
use function trigger_error;
use const E_USER_WARNING;

final class FixtureInstallTriggerErrorMacroSet extends MacroSet
{

	/**
	 * Fires trigger_error() from its own install(), at registration time, which the vendor error containment covers.
	 */
	public static function install(Compiler $compiler): self
	{
		trigger_error('fixture install-time notice', E_USER_WARNING);

		$me = new self($compiler);
		$me->addMacro(
			'fixtureInstallTriggerErrorMacro',
			'/* fixtureInstallTriggerErrorMacro */',
			'/* /fixtureInstallTriggerErrorMacro */',
		);

		return $me;
	}

}
