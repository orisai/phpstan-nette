<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\VerbosityLevel;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Bound\BoundLocals;
use function assert;

/** A binding the typer does not read leaves a local unknown only where it may run between its write and the read. */
final class AssignedValueTyperBindingTest extends PHPStanTestCase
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

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideBodies(): iterable
	{
		yield 'an include before the assignment' => ['includeBefore', 'stdClass'];
		yield 'an include after the read' => ['includeAfter', 'stdClass'];
		yield 'a resolved include not writing it' => ['resolvedIncludeNotWriting', 'stdClass'];
		yield 'a resolved include writing it' => ['resolvedIncludeWriting', 'mixed'];
		yield 'an unresolved include between' => ['unresolvedIncludeBetween', 'mixed'];
		yield 'an include in a branch that leaves' => ['includeInALeavingBranch', 'stdClass'];
		yield 'an include in a loop holding the read' => ['includeInALoop', 'mixed'];
		yield 'extract() before the assignment' => ['extractBefore', 'stdClass'];
		yield 'extract() after the read' => ['extractAfter', 'stdClass'];
		yield 'extract() between' => ['extractBetween', 'mixed'];
		yield 'extract() in a branch that leaves' => ['extractInALeavingBranch', 'stdClass'];
		yield 'extract() in a loop holding the read' => ['extractInALoop', 'mixed'];
		yield 'a reference made to it' => ['referenced', 'mixed'];
		yield 'a by-reference parameter' => ['referenceParameter', 'stdClass'];
	}

	/**
	 * @dataProvider provideBodies
	 */
	public function testABindingTheTyperDoesNotReadMattersOnlyBetweenTheWriteAndTheRead(
		string $method,
		string $type
	): void
	{
		self::assertSame($type, $this->typed($method));
	}

	private function typed(string $method): string
	{
		$reflectionProvider = self::createReflectionProvider();
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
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
		$line = (new ReflectionMethod(BoundLocals::class, $method))->getStartLine();
		assert($line !== false);
		$node = $summaries->methodNode(self::File, $line, $method, BoundLocals::class);
		self::assertNotNull($node);
		$call = (new NodeFinder())->findFirst(
			[$node],
			static fn (Node $candidate): bool => $candidate instanceof StaticCall
				&& $candidate->name instanceof Identifier
				&& $candidate->name->toString() === 'read',
		);
		assert($call instanceof StaticCall);
		$read = $call->getArgs()[0]->value;
		assert($read instanceof Variable);
		$readSet = [];

		return $typer->typeOf(
			$read,
			new Frame($class, $class, $method, self::File, Frame::bodyKey(self::File, $node), $node),
			$readSet,
		)->describe(VerbosityLevel::precise());
	}

}
