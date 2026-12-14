<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

/**
 * A {templateType} params class exposing one filter and one function through processParams() docblock tags, both typed
 * int, so a wrong call reports the method's own argument.type error.
 */
final class FixtureTemplateTypeCustoms
{

	/**
	 * @filter
	 */
	public function myTplFilter(int $a): string
	{
		return (string) $a;
	}

	/**
	 * @function
	 */
	public function myTplFunction(int $a): string
	{
		return (string) $a;
	}

}
