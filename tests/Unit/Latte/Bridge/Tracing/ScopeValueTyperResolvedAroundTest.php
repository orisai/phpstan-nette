<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\ResolvedAround\PassAskingForCalls;
use function array_map;
use function assert;

/**
 * An extension leaves the expression it is resolving to PHPStan, so what a pass types depends on what is resolved
 * around it: no pass stands in for one walked where another of its expressions is being resolved.
 */
final class ScopeValueTyperResolvedAroundTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FILE = __DIR__ . '/Fixtures/ResolvedAround/PassAskingForCalls.php';

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/resolved-around.neon'];
	}

	public function testAKeptPassIsTakenOnlyWhereTheSameExpressionsAreResolvedAroundIt(): void
	{
		$questions = self::service('orisai.trace.openQuestions', OpenQuestions::class);
		$typer = self::typer();
		$before = $questions->computations()['scope pass'] ?? 0;
		$questions->enter(AnsweredCallResolver::QUESTION);
		try {
			self::assertSame(['string', "'answer 2'"], self::typesOf($typer, 'two', 0));
			self::assertSame(["'answer 1'", "'answer 2'"], self::typesOf($typer, 'two', null));
			self::assertSame(["'answer 1'", 'string'], self::typesOf($typer, 'two', 1));
			self::assertSame(['string', "'answer 2'"], self::typesOf($typer, 'two', 0));
			self::assertSame(["'answer 1'", "'answer 2'"], self::typesOf($typer, 'two', null));
		} finally {
			$questions->leave();
		}

		self::assertSame(3, ($questions->computations()['scope pass'] ?? 0) - $before);
	}

	public function testAPassWithAnExpressionResolvedAroundItIsNotStored(): void
	{
		$typer = self::typer();
		self::assertSame(['string'], self::typesOf($typer, 'one', 0));
		self::assertSame(["'answer 3'"], self::typesOf($typer, 'one', null));
	}

	private static function typer(): ScopeValueTyper
	{
		return ScopeValueTypers::create(
			self::getContainer(),
			null,
			self::service('orisai.trace.sharedRichParser', Parser::class),
			self::service('orisai.trace.openQuestions', OpenQuestions::class),
			self::service('orisai.nette.openResolutions', OpenResolutions::class),
		);
	}

	/**
	 * @return list<string> the types of the values the method assigns, the one at the index being resolved around
	 */
	private static function typesOf(ScopeValueTyper $typer, string $method, ?int $resolved): array
	{
		$finder = new NodeFinder();
		$ast = self::service('orisai.trace.sharedRichParser', Parser::class)->parseFile(self::FILE);
		$node = $finder->findFirst(
			$ast,
			static fn ($node): bool => $node instanceof ClassMethod && $node->name->toString() === $method,
		);
		assert($node instanceof ClassMethod);
		$values = array_map(
			static fn (Assign $assign): Expr => $assign->expr,
			$finder->findInstanceOf($node, Assign::class),
		);

		$class = self::createReflectionProvider()->getClass(PassAskingForCalls::class);
		$frame = new Frame($class, $class, $method, self::FILE, Frame::bodyKey(self::FILE, $node), $node);
		$scope = self::getContainer()->getByType(ScopeFactory::class)->create(ScopeContext::create(self::FILE));
		$resolving = self::service('answeredCallResolver', AnsweredCallResolver::class)->resolving;
		if ($resolved !== null) {
			$resolving->add($values[$resolved], $scope);
		}

		try {
			$types = $readSet = [];
			foreach ($values as $value) {
				$types[] = $typer->typeOf($value, $frame, $readSet)->describe(VerbosityLevel::precise());
			}

			return $types;
		} finally {
			if ($resolved !== null) {
				$resolving->remove($values[$resolved], $scope);
			}
		}
	}

	/**
	 * @template T of object
	 * @param class-string<T> $class
	 * @return T
	 */
	private static function service(string $name, string $class): object
	{
		$service = self::getContainer()->getService($name);
		assert($service instanceof $class);

		return $service;
	}

}
