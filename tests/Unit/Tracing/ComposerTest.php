<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\TraceHooks;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Compose\Values;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\ComposerBase;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\ComposerChild;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\ComposerProduct;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Outside\ComposerOutside;
use function array_keys;
use function assert;
use function implode;
use function in_array;
use function realpath;
use function sort;
use function strlen;
use function strncmp;
use function strrpos;
use function strtolower;
use function substr;

final class ComposerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testBranchesJoinAndDecidedConditionsPrune(): void
	{
		self::assertSame(['after' => 'always', 'inElseif' => 'maybe', 'inIf' => 'maybe'], $this->marks('branches'));
	}

	public function testOperandsThatMayNotRunMakeTheirCallsMaybe(): void
	{
		self::assertSame(['helped' => 'maybe', 'otherHelped' => 'maybe'], $this->marks('operands'));
	}

	public function testReturnsRunOnInTheCallerAndThrowsLeave(): void
	{
		self::assertSame(['afterReturn' => 'maybe', 'afterThrow' => 'maybe'], $this->marks('exits'));
		self::assertSame(['afterReturn' => 'always'], $this->marks('exits', Flow::THROW));
	}

	public function testAnEnteredCallTheHooksTerminateLeavesByThrowing(): void
	{
		self::assertSame(['afterDeny' => 'always'], $this->marks('denials'));
		self::assertSame(['denied' => 'always'], $this->marks('denials', Flow::THROW));
	}

	public function testLoopsMayNotRunAndDoRunsOnce(): void
	{
		self::assertSame(['inDo' => 'always', 'inLoop' => 'maybe'], $this->marks('loops'));
	}

	public function testTryCatchAndFinally(): void
	{
		self::assertSame(['inCatch' => 'maybe', 'inFinally' => 'always', 'inTry' => 'maybe'], $this->marks('tries'));
	}

	public function testSwitchFallsThroughUntilABreak(): void
	{
		self::assertSame(['one' => 'maybe', 'other' => 'maybe', 'two' => 'maybe'], $this->marks('switches'));
	}

	// A local holds what it was last assigned, an alias and a returned value the same object, and a value a loop's run
	// leaves for the next one is held there.
	public function testLocalsHoldTheObjectsAssignedToThem(): void
	{
		self::assertSame(
			[
				'alias:made' => 'always',
				'carried:made' => 'maybe',
				'replaced:' => 'always',
				'returned:made' => 'always',
			],
			$this->marks('values'),
		);
	}

	// A `new` reached through different calls of its body is another object for each, and a recursion names finitely many.
	public function testAnObjectIsCreatedPerCallSiteOfItsBody(): void
	{
		self::assertSame(
			[
				'nested:new:ComposerProduct,new:ComposerProduct' => 'always',
				'oneCall:new:ComposerProduct' => 'always',
				'productConstructed' => 'always',
				'recursive:new:ComposerProduct' => 'always',
				'twoCalls:new:ComposerProduct,new:ComposerProduct' => 'always',
			],
			$this->marks('callSiteAllocations'),
		);
	}

	// A local or a return that may be an object the trace does not know keeps it through a join with a known one.
	public function testAnObjectTheTraceDoesNotKnowSurvivesAJoin(): void
	{
		self::assertSame(
			[
				'afterLoop:@unknown,new:ComposerProduct' => 'always',
				'inLoop:@unknown' => 'maybe',
				'joined:@unknown,new:ComposerProduct' => 'always',
				'productConstructed' => 'always',
				'returned:@unknown,new:ComposerProduct' => 'always',
				'scalar:' => 'always',
			],
			$this->marks('unknownObjects'),
		);
	}

	public function testRecursionStopsAndCallsBindForTheTracedClass(): void
	{
		self::assertSame(
			['baseLexical' => 'always', 'childHook' => 'always', 'recursed' => 'always'],
			$this->marks('recursion'),
		);
	}

	public function testCallsWhoseBodyIsNotReadReachTheOpaqueHookAndModelsTakePrecedence(): void
	{
		self::assertSame(
			[
				'byReferenceEntered' => 'always',
				'followed' => 'always',
				'inCallback' => 'maybe',
				'opaque:limit:' . ComposerOutside::class . '::chain9()' => 'always',
				'opaque:unbound:?' => 'always',
				'opaque:unreadable:Closure::fromCallable()' => 'always',
				'opaque:unresolved:?' => 'always',
			],
			$this->marks('opaque'),
		);
	}

	public function testAFieldOfAnObjectTheHooksSaySoOfIsKept(): void
	{
		self::assertSame(['field:made' => 'always'], $this->marks('fields'));
	}

	public function testACallAModelMakesIsHandedItsArgumentsAndItsResultIsTheModelledCallsValue(): void
	{
		self::assertSame(['calledBack:made' => 'always', 'given:made' => 'always'], $this->marks('calledBack'));
	}

	public function testAMethodWithoutABodyIsOfferedToTheModel(): void
	{
		self::assertSame(['bodiless:made' => 'always', 'given:made' => 'always'], $this->marks('bodiless'));
	}

	public function testAModelMayConstructAnObjectThatBecomesTheCallsValue(): void
	{
		self::assertSame(
			['constructed:new:ComposerProduct' => 'always', 'productConstructed' => 'always'],
			$this->marks('constructed'),
		);
	}

	public function testACallOfAMethodTheClassDoesNotDeclareIsOfferedToTheHooks(): void
	{
		self::assertSame(['undeclared:made' => 'always'], $this->marks('undeclared'));
	}

	public function testACallableParameterTheBodyNeverWritesRunsCertainlyWhereItIsInvoked(): void
	{
		self::assertSame(['ranMaybe' => 'maybe', 'ranNow' => 'always'], $this->marks('invokedParameter'));
	}

	public function testAClosureTheDriverRunsHasItsParametersBoundByPosition(): void
	{
		self::assertSame(['first:' => 'always', 'second:bound' => 'always'], $this->marks('boundClosure'));
	}

	/**
	 * @return array<string, 'always'|'maybe'>
	 */
	private function marks(string $method, string $bucket = Flow::NEXT): array
	{
		$reflectionProvider = self::createReflectionProvider();
		$root = realpath(__DIR__ . '/Fixtures');
		self::assertNotFalse($root);

		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$composer = new Composer(
			$reflectionProvider,
			new MethodSummaries($parser),
			new CallResolver(),
			new VendorBoundary(
				static fn (string $file): bool => strncmp($file, $root, strlen($root)) === 0
					&& strncmp($file, $root . '/Outside', strlen($root . '/Outside')) !== 0,
			),
			new class implements TraceHooks {

				public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
				{
					if (
						$stmt instanceof Expression
						&& $stmt->expr instanceof FuncCall
						&& $stmt->expr->name instanceof Name
						&& $stmt->expr->name->toString() === 'mark'
						&& ($stmt->expr->args[0] ?? null) instanceof Arg
						&& $stmt->expr->args[0]->value instanceof String_
					) {
						$domain = $state->getDomain();
						assert($domain instanceof MarkState);
						$mark = $stmt->expr->args[0]->value->value;
						$held = $stmt->expr->args[1] ?? null;
						if ($held instanceof Arg) {
							$ids = [];
							foreach (array_keys(Values::of($held->value, $frame, $state, $this)) as $id) {
								$ids[] = ValueId::isAllocation($id)
									? 'new:' . substr(
										ValueId::allocatedClass($id),
										(int) strrpos(ValueId::allocatedClass($id), '\\') + 1,
									)
									: $id;
							}

							sort($ids);
							$mark .= ':' . implode(',', $ids);
						}

						return $state->withDomain($domain->with($mark));
					}

					return $state;
				}

				public function skipsCall(ReflectionMethod $target, Frame $frame): bool
				{
					return false;
				}

				public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
				{
					return in_array($target->getName(), ['modelled', 'constructed'], true);
				}

				public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
				{
					return $expr instanceof New_
						&& !($expr->class instanceof Name && $expr->class->toString() === ComposerProduct::class)
						? ['made' => true]
						: [];
				}

				public function iterated(Expr $expr, Frame $frame, PathState $state): array
				{
					return [];
				}

				public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
				{
					foreach ($call->getArgs() as $arg) {
						if ($arg->value instanceof Variable && in_array($arg->value->name, ['traced', 'value'], true)) {
							return true;
						}
					}

					return false;
				}

				public function escaped(array $ids, Frame $frame, PathState $state): PathState
				{
					return $state;
				}

				public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
				{
					return $state;
				}

				public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
				{
					$first = $call->getArgs()[0]->value ?? null;
					if ($target->getName() === 'constructed') {
						return [[new New_(
							new FullyQualified(ComposerProduct::class),
							[],
							$call->getAttributes(),
						), '', [], true]];
					}

					return $target->getName() === 'modelled' && $first instanceof Variable && $first->name === 'value'
						? [[new Variable('this'), 'factory', [new New_(new Name(stdClass::class))], true]]
						: [];
				}

				public function holdsFields(string $id): bool
				{
					return $id === 'made';
				}

				public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
				{
					$domain = $state->getDomain();
					assert($domain instanceof MarkState);

					return $state->withDomain(
						$domain->with('opaque:' . $call->getReason() . ':' . ($call->getCallee() ?? '?')),
					);
				}

				public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
				{
					return null;
				}

				public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
				{
					return null;
				}

				public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
				{
					return null;
				}

				public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
				{
					return $call->name instanceof Identifier && $call->name->toString() === 'notDeclared'
						? [Flow::NEXT, $state->withLocal(
							$frame->activation(),
							ValueId::result($call),
							['made' => true],
						)]
						: null;
				}

				public function mayTerminate(string $methodName): bool
				{
					return $methodName === 'deny';
				}

				public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
				{
					return $target->getName() === 'deny';
				}

				public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
				{
					if ($condition instanceof ConstFetch) {
						return strtolower($condition->name->toString()) === 'true';
					}

					return null;
				}

				public function allocation(
					New_ $call,
					ClassReflection $class,
					string $id,
					Frame $frame,
					PathState $state
				): ?PathState
				{
					return $class->getName() === ComposerProduct::class ? $state : null;
				}

				public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
				{
					return null;
				}

				public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
				{
					return $state;
				}

				public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
				{
					return false;
				}

				public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
				{
					return false;
				}

				/**
				 * @param list<Stmt> $stmts
				 */
				public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
				{
					return $state;
				}

			},
			$reflectionProvider->getClass(ComposerChild::class),
		);

		$states = [new PathState([], new MarkState([]))];
		if ($method === 'boundClosure') {
			$class = $reflectionProvider->getClass(ComposerChild::class);
			$native = $class->getNativeReflection()->getMethod($method);
			$file = $native->getFileName();
			self::assertIsString($file);
			$node = (new MethodSummaries($parser))->methodNode($file, (int) $native->getStartLine(), $method);
			self::assertNotNull($node);
			$closure = (new NodeFinder())->findFirstInstanceOf($node->stmts ?? [], Closure::class);
			self::assertInstanceOf(Closure::class, $closure);
			$flow = $composer->invokeClosure(
				$closure,
				$reflectionProvider->getClass(ComposerBase::class),
				$file,
				$states,
				null,
				[1 => ['bound' => true]],
			);
		} else {
			$flow = $composer->invokeNamed($method, $states);
		}

		$states = $flow->states($bucket);
		self::assertCount(1, $states);
		$domain = $states[0]->getDomain();
		assert($domain instanceof MarkState);

		return $domain->getMarks();
	}

}
