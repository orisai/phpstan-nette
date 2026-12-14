<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Fixtures\Support;

/**
 * Expression sources for the {varType} fixtures: each method's native return type is wider than its PHPDoc one, which
 * separates varTypeNativeType from varTypeType.
 */
final class VarTypeExpressionFixtureSource
{

	/**
	 * @return array<string>
	 */
	public static function rows(): array
	{
		return ['a'];
	}

	public static function maybeString(): ?string
	{
		return null;
	}

}
