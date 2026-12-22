<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version\Latte2;

use OriPhpstan\Nette\Latte\Includes\TagArgument;
use OriPhpstan\Nette\Latte\Version\Latte2\MacroTokensArguments;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;

/**
 * @group latte2
 */
final class MacroTokensArgumentsTest extends BaseTestCase
{

	public function testALiteralIsTypedByItsValue(): void
	{
		self::assertSame(
			['1', "'x'", 'true', 'null', 'float', null, '-1'],
			array_map(
				static fn (TagArgument $arg): ?string => $arg->getLiteralType(),
				MacroTokensArguments::parse("a: 1, b: 'x', c: TRUE, d: null, e: 1.5, f: 0x1A, g: -1"),
			),
		);
	}

	public function testAnEmptyValueAndANonLiteralTokenClassifyAsNothing(): void
	{
		self::assertSame(
			[['a', '', false, null, null], [null, 'CONSTANT', false, null, null], ['b', 'PHP_EOL', false, null, null]],
			array_map(
				static fn (TagArgument $arg): array => [
					$arg->getName(),
					$arg->getSource(),
					$arg->isSpread(),
					$arg->getVariable(),
					$arg->getLiteralType(),
				],
				MacroTokensArguments::parse('a:, CONSTANT, b: PHP_EOL'),
			),
		);
	}

}
