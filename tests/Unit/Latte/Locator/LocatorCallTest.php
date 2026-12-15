<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Locator;

use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class LocatorCallTest extends BaseTestCase
{

	public function testArgumentsAreTheValuesOfTheCallsArgumentsByPosition(): void
	{
		$name = new String_('welcome');
		$variables = new Variable('variables');
		$call = new LocatorCall(
			'App\Mail\Mailer::send',
			'/project/app/Mail/Mailer.php',
			[new Arg($name), new Arg($variables)],
			['welcome', null],
			$this->createMock(ReflectionProvider::class),
		);

		self::assertSame($name, $call->getArgument(0));
		self::assertSame($variables, $call->getArgument(1));
		self::assertNull($call->getArgument(2));
		self::assertSame('welcome', $call->getStringArgument(0));
		self::assertNull($call->getStringArgument(1));
	}

}
