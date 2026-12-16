<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Facts\ControlFlow;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\VerbosityLevel;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Bound\BoundLocals;
use function array_map;
use function assert;

/** The reads of a local in one body share what its calls and includes leave, so the flow answers them once. */
final class AssignedValueTyperAssumptionsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const File = __DIR__ . '/../Fixtures/Bound/BoundLocals.php';

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/binding-includes.neon'];
	}

	public function testTheReadsOfALocalPastAnIncludeShareItsReachingWrites(): void
	{
		$reflectionProvider = self::createReflectionProvider();
		$summaries = self::getContainer()->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);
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
			self::getContainer()->getByType(FileTypeMapper::class),
		);
		$class = $reflectionProvider->getClass(BoundLocals::class);
		$method = 'resolvedIncludeReadTwice';
		$line = (new ReflectionMethod(BoundLocals::class, $method))->getStartLine();
		assert($line !== false);
		$node = $summaries->methodNode(self::File, $line, $method, BoundLocals::class);
		self::assertNotNull($node);
		$reads = array_map(
			static function (Node $call): Variable {
				assert($call instanceof StaticCall);
				$read = $call->getArgs()[0]->value;
				assert($read instanceof Variable);

				return $read;
			},
			(new NodeFinder())->find(
				[$node],
				static fn (Node $candidate): bool => $candidate instanceof StaticCall
					&& $candidate->name instanceof Identifier
					&& $candidate->name->toString() === 'read',
			),
		);
		self::assertCount(2, $reads);
		$frame = new Frame($class, $class, $method, self::File, Frame::bodyKey(self::File, $node), $node);
		$readSet = [];

		self::assertSame('stdClass', $typer->typeOf($reads[0], $frame, $readSet)->describe(VerbosityLevel::precise()));
		$computed = ControlFlow::reachingComputed();
		self::assertSame('stdClass', $typer->typeOf($reads[1], $frame, $readSet)->describe(VerbosityLevel::precise()));

		self::assertSame(0, ControlFlow::reachingComputed() - $computed);
	}

}
