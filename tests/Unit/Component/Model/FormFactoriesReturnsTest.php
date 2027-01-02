<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use OriPhpstan\Nette\Component\Model\FormFactories;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures\PrefixedReturns;

final class FormFactoriesReturnsTest extends BaseTestCase
{

	public function testAMethodReturnsItsReceiverByTheTagPhpstanTakes(): void
	{
		$returns = [];
		foreach (['plain', 'prefixed', 'overridden', 'other'] as $method) {
			$returns[$method] = FormFactories::returnsReceiver(new ReflectionMethod(PrefixedReturns::class, $method));
		}

		self::assertSame(['plain' => true, 'prefixed' => true, 'overridden' => true, 'other' => false], $returns);
	}

}
