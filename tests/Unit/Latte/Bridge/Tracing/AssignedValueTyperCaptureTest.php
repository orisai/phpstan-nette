<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Expr\Closure as ClosureNode;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineCapture;
use function assert;
use function spl_object_id;

final class AssignedValueTyperCaptureTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const File = __DIR__ . '/../Fixtures/OneLineBodies/OneLineCapture.php';

	public function testALocalAClosureCapturesIsTypedFromItsMethodOfALineHoldingAnotherOne(): void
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
			$summaries,
		);
		$class = $reflectionProvider->getClass(OneLineCapture::class);
		$method = $summaries->methodNode(self::File, 8, 'fill', OneLineCapture::class);
		self::assertNotNull($method);
		$closure = (new NodeFinder())->findFirstInstanceOf([$method], ClosureNode::class);
		self::assertNotNull($closure);

		$frame = new Frame($class, $class, '{closure}', self::File, 'closure:' . spl_object_id($closure), $closure);
		$readSet = [];

		self::assertSame(
			'string',
			$typer->typeOf(new Variable('label'), $frame, $readSet)->describe(VerbosityLevel::precise()),
		);
	}

}
