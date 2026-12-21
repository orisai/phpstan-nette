<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Doubled;

use PHPUnit\Framework\TestCase;

final class DoubledPresenterTest extends TestCase
{

	public function testDoubled(): void
	{
		self::assertNotNull($this->createMock(DoubledPresenter::class));
	}

}
