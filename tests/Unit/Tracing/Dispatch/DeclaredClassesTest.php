<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Dispatch;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Dispatch\DeclarationMemo;
use OriPhpstan\Nette\Tracing\Dispatch\DeclaredClasses;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\DeclaredReceivers;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\DeclaredTarget;
use function assert;
use function realpath;
use function sort;

final class DeclaredClassesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheDeclaredClassOfEachKindOfReceiverAlsoFromTheMemo(): void
	{
		$reflectionProvider = self::createReflectionProvider();
		$class = $reflectionProvider->getClass(DeclaredReceivers::class);
		$file = realpath(__DIR__ . '/../Fixtures/DeclaredReceivers.php');
		self::assertNotFalse($file);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$node = (new MethodSummaries($parser))->methodNode(
			$file,
			(int) $class->getNativeReflection()->getMethod('cases')->getStartLine(),
			'cases',
		);
		self::assertNotNull($node);
		$probe = (new NodeFinder())->findFirst(
			$node->stmts ?? [],
			static fn ($inner): bool => $inner instanceof FuncCall
				&& $inner->name instanceof Name
				&& $inner->name->toString() === 'probe',
		);
		self::assertInstanceOf(FuncCall::class, $probe);

		$memo = new DeclarationMemo();
		$frame = new Frame($class, $class, 'cases', $file, 'cases', $node);
		foreach ([new DeclaredClasses($reflectionProvider, $memo), new DeclaredClasses(
			$reflectionProvider,
			$memo,
		)] as $declared) {
			$classes = [];
			foreach ($probe->getArgs() as $arg) {
				$found = $declared->classOf($arg->value, $frame);
				$classes[] = $found === null ? null : $found->getName();
			}

			$this->assertCases($classes, $declared, $file);
		}
	}

	/**
	 * @param list<string|null> $classes
	 */
	private function assertCases(array $classes, DeclaredClasses $declared, string $file): void
	{
		self::assertSame(
			[
				DeclaredTarget::class,
				null,
				DeclaredTarget::class,
				DeclaredTarget::class,
				DeclaredTarget::class,
				null,
				DeclaredTarget::class,
				DeclaredTarget::class,
				null,
				DeclaredTarget::class,
				null,
				DeclaredTarget::class,
				DeclaredTarget::class,
				DeclaredTarget::class,
				null,
			],
			$classes,
		);

		$files = $declared->getReadFiles();
		sort($files);
		self::assertSame(
			[$file, realpath(__DIR__ . '/../Fixtures/DeclaredTarget.php')],
			$files,
		);
	}

}
