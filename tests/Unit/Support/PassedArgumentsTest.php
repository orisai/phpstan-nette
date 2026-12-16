<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\PassedArguments;
use OriPhpstan\Trace\Facts\ControlFlow;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\ParserFactory;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

final class PassedArgumentsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheFlowAnswersABodyAndANameOnce(): void
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			'<?php function f() { $x = 1; strlen($x); return $x; }',
		);
		$function = $stmts[0] ?? null;
		assert($function instanceof Function_);
		$return = $function->stmts[2];
		assert($return instanceof Return_ && $return->expr !== null);
		$effects = VariableEffects::of($function);
		$arguments = new PassedArguments(self::createReflectionProvider());
		$read = static function (): void {
		};

		$first = $arguments->assumptions($effects, 'x', null, $read);
		$effects->flow()->reachingWrites($return->expr, 'x', $first);
		$computed = ControlFlow::reachingComputed();
		$second = $arguments->assumptions($effects, 'x', null, $read);
		$effects->flow()->reachingWrites($return->expr, 'x', $second);

		self::assertFalse($first->isEmpty());
		self::assertSame(0, ControlFlow::reachingComputed() - $computed);
	}

}
