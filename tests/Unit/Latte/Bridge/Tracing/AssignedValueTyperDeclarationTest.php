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
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Declared\DeclaredLocals;
use function assert;

/** An inline `@var` types a local where its statement ran on every path before the read and nothing changed it since. */
final class AssignedValueTyperDeclarationTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const File = __DIR__ . '/../Fixtures/Declared/DeclaredLocals.php';

	public function testADeclarationTypesOnlyTheReadsAfterIt(): void
	{
		self::assertSame('object', $this->typed('later', 10));
		self::assertSame(DeclaredLocals::class, $this->typed('earlier', 18));
		self::assertSame('object', $this->typed('rebound', 25));
		self::assertSame(DeclaredLocals::class, $this->typed('passedByValue', 36));
		self::assertSame('object', $this->typed('passedByReference', 44));
		self::assertSame(DeclaredLocals::class, $this->typed('prefixed', 52));
	}

	private function typed(string $method, int $line): string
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
			self::getContainer()->getByType(FileTypeMapper::class),
		);
		$class = $reflectionProvider->getClass(DeclaredLocals::class);
		$node = $summaries->methodNode(self::File, $line, $method, DeclaredLocals::class);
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
