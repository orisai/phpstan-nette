<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Analyzer;

use ArrayObject;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Analyzer\HandlerEnds;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

final class HandlerEndsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAHandlerMethodOfABuiltInClassIsReadFromItsStubAndEndsNothing(): void
	{
		$reflectionProvider = self::createReflectionProvider();
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$ends = new HandlerEnds($reflectionProvider, $parser, new DependencyRecorder());

		$handler = new Array_([
			new ArrayItem(new Variable('this')),
			new ArrayItem(new String_('append')),
		]);

		self::assertSame(
			Certainty::NEVER,
			$ends->ofHandlerOf($handler, $reflectionProvider->getClass(ArrayObject::class)),
		);
	}

}
