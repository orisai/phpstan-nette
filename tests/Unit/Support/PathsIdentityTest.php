<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\PathsIdentity;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function realpath;

final class PathsIdentityTest extends BaseTestCase
{

	public function testAReorderedDuplicatedOrUnresolvedDeclarationIsTheSame(): void
	{
		$here = realpath(__DIR__);
		$parent = realpath(__DIR__ . '/..');
		self::assertNotFalse($here);
		self::assertNotFalse($parent);

		self::assertSame([$parent, $here], PathsIdentity::of([$here, $parent]));
		self::assertSame([$parent, $here], PathsIdentity::of([__DIR__ . '/../Support', $parent, $here]));
		self::assertSame([$here, '/~missing'], PathsIdentity::of(['/~missing', $here]));
	}

}
