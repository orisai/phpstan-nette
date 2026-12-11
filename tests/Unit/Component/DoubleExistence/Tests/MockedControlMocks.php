<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\Tests;

use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\App\MockedControl;

final class MockedControlMocks
{

	public function mock(TestCase $case): MockedControl
	{
		return $case->createMock(MockedControl::class);
	}

}
