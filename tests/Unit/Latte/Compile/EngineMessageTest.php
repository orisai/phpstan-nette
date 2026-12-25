<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Compile;

use OriPhpstan\Nette\Latte\Compile\EngineMessage;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class EngineMessageTest extends BaseTestCase
{

	/**
	 * @dataProvider provideMessages
	 */
	public function testThePositionIsLeftOut(string $expected, string $message): void
	{
		self::assertSame($expected, EngineMessage::withoutPosition($message));
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideMessages(): iterable
	{
		yield 'an exception of Latte 3' => ['Unexpected tag {else}', 'Unexpected tag {else} (on line 2 at column 1)'];
		yield 'with its file' => ['Unexpected end', "Unexpected end (in 'a/b.latte' on line 2 at column 1)"];
		yield 'a deprecation of Latte 3' => [
			'Missing comma before tag arguments.',
			'Missing comma before tag arguments on line 2 at column 9.',
		];

		yield 'a deprecation of Latte 2' => [
			'Macro {includeblock} is deprecated',
			'Macro {includeblock} is deprecated (on line 12)',
		];

		yield 'a token of Latte 2' => ["Unexpected '§'.", "Unexpected '§' on line 3, column 7."];
		yield 'an element left open' => [
			'Unexpected </span>, expecting </div>',
			'Unexpected </span>, expecting </div> for element started on line 1 at column 1 (on line 2 at column 3)',
		];

		yield 'an attribute left open' => [
			'Unexpected end, expecting end of HTML attribute',
			'Unexpected end, expecting end of HTML attribute started on line 1 at column 9 (on line 2 at column 3)',
		];

		yield 'a text of the template' => ["Unexpected 'on line 5'", "Unexpected 'on line 5' (on line 1 at column 2)"];
		yield 'no position' => ['Filters are deprecated', 'Filters are deprecated'];
	}

	public function testTheLineOfAMessage(): void
	{
		self::assertSame(12, EngineMessage::lineOf('Missing comma on line 12 at column 9.'));
		self::assertSame(1, EngineMessage::lineOf('Missing comma.'));
	}

}
