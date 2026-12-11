<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\FreedIds;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function gc_collect_cycles;
use function spl_object_id;

// The typer keeps the locals of a body until the summaries are released, by the frame's key and the body's identity: a
// body created later taking the identity of a freed one under the same key is typed for itself. The driver's frames
// share one key.
final class AssignedValueTyperIdentityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testABodyTakingTheIdentityOfAFreedOneIsTypedForItself(): void
	{
		$reflectionProvider = self::createReflectionProvider();
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$summaries = new MethodSummaries($parser);
		$typer = new AssignedValueTyper(
			$reflectionProvider,
			new TemplateRecognizer(
				$reflectionProvider,
				$summaries,
				new VendorBoundary(static fn (): bool => true),
				new CallResolver(),
				null,
			),
			new CallResolver(),
			Closure::fromCallable(static fn (): bool => true),
			null,
			$summaries,
		);
		$class = $reflectionProvider->getClass(stdClass::class);
		$read = new Variable('x');

		$name = new Identifier('entry');
		$probe = static fn (): ClassMethod => new ClassMethod($name);
		$freed = new ClassMethod(new Identifier('entry'), ['stmts' => [self::assignment(new Int_(1))]]);
		$id = spl_object_id($freed);
		self::assertSame('int', self::typed($typer, $read, self::frame($class, $freed)));
		unset($freed);
		gc_collect_cycles();

		$taken = FreedIds::takenBy($id, $probe);
		self::assertNotNull($taken);
		$taken->stmts = [self::assignment(new String_('a'))];
		self::assertSame('string', self::typed($typer, $read, self::frame($class, $taken)));
	}

	/**
	 * @param Int_|String_ $value
	 */
	private static function assignment($value): Expression
	{
		return new Expression(new Assign(new Variable('x'), $value));
	}

	private static function frame(ClassReflection $class, ClassMethod $body): Frame
	{
		return new Frame($class, $class, 'entry', '', 'entry', $body);
	}

	private static function typed(AssignedValueTyper $typer, Variable $read, Frame $frame): string
	{
		$readSet = [];

		return $typer->typeOf($read, $frame, $readSet)->describe(VerbosityLevel::precise());
	}

}
