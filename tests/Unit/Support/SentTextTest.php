<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Generator;
use OriPhpstan\Nette\Support\SentText;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function json_decode;
use function json_encode;
use const JSON_INVALID_UTF8_IGNORE;
use const JSON_THROW_ON_ERROR;

final class SentTextTest extends BaseTestCase
{

	/**
	 * @param mixed $data
	 *
	 * @dataProvider provideData
	 */
	public function testTheDataArriveAsSent($data, bool $isAsWritten): void
	{
		$encoded = SentText::encode($data);

		self::assertSame($isAsWritten, $encoded === $data);
		self::assertSame($data, SentText::decode(self::sent($encoded)));
	}

	/**
	 * @return Generator<string, array{mixed, bool}>
	 */
	public function provideData(): Generator
	{
		yield 'nothing' => [null, true];
		yield 'a number' => [1, true];
		yield 'a printable text' => ['Příliš', true];
		yield 'a list' => [['a', 1, true, null, ['b' => ['c']]], true];
		yield 'an unprintable text' => ["A\xE9", false];
		yield 'an unprintable text below' => [['a', ['b' => ["A\xE9", 2]]], false];
		yield 'an unprintable key' => [["A\xE9" => 'a', 3 => 'b'], false];
		yield 'a text written as an encoded one' => ["\0base64:QQ==", false];
	}

	public function testAPrintedTextLacksTheBytesPhpstanCannotSend(): void
	{
		self::assertSame('Příliš', SentText::printable('Příliš'));
		self::assertSame(self::sent("Method A\xE9::b\xE8()"), SentText::printable("Method A\xE9::b\xE8()"));
	}

	/**
	 * What the main process gets of the data a worker returns.
	 *
	 * @param mixed $data
	 * @return mixed
	 */
	private static function sent($data)
	{
		return json_decode(
			json_encode($data, JSON_INVALID_UTF8_IGNORE | JSON_THROW_ON_ERROR),
			true,
			512,
			JSON_THROW_ON_ERROR,
		);
	}

}
