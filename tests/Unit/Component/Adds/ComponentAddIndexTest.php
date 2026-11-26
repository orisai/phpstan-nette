<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ComponentAdd;
use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\Packed;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function preg_match;

final class ComponentAddIndexTest extends TestCase
{

	use VersionGroupGate;

	public function testTheFactsOfAFileReadBackAsTheyWereInTheirOrder(): void
	{
		$adds = [
			[ComponentAdd::ADD, 'A', 'm', [['this']], ['lit', '0'], [], -1, [], null, []],
			[ComponentAdd::HAND, 'A', 'm{closure}', [['unknown']], [], ['func', 'f'], 0, [], null, []],
			[ComponentAdd::ADD, 'A', 'm', [['property', 'grid']], [], [], -1, [], null, []],
			[
				ComponentAdd::HAND,
				null,
				'{main}',
				[['new', 'A']],
				[],
				['new', 'Nette\Application\UI\Form'],
				ComponentAdd::NAMED,
				[0 => ['lit', '1'], 'name' => ['const', 'A', 'NAME'], 'parent' => []],
				'parent',
				[],
			],
			[ComponentAdd::ADD, 'A', 'm', [['this']], [], [], -1, [], null, ['B', 'static']],
		];

		self::assertSame($adds, ComponentAddIndex::decode(ComponentAddIndex::encode($adds)));
	}

	public function testANameThatIsNotUtf8ReadsBackAsItWasSpelled(): void
	{
		$adds = [[ComponentAdd::ADD, 'A', 'm', [['this']], ['lit', "\xff\xfe"], [], -1, [], null, []]];

		self::assertSame($adds, ComponentAddIndex::decode(ComponentAddIndex::encode($adds)));
		// A worker's facts reach the end of the run through PHPStan's transport, which keeps valid UTF-8 only.
		self::assertSame(1, preg_match('//u', ComponentAddIndex::encode($adds)));
		self::assertSame(1, preg_match('//u', Packed::pack($adds)));
		self::assertSame($adds, Packed::unpack(Packed::pack($adds)));
	}

}
