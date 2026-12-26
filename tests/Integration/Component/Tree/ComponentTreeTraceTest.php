<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use OriPhpstan\Nette\Component\Tracing\TracedComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeTraceHooks;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Dispatch\DeclarationMemo;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeFactoryForm;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeForm;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeMadeOwner;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeOverridingFactoryForm;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeOwner;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeOwnerChild;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function implode;
use function strrpos;
use function substr;

/**
 * The component tree traced per class (TracedComponentChildren): what a read of a child path gives after the
 * constructor's adds and removals and the lazy read's factory.
 */
final class ComponentTreeTraceTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{class-string, string, string}>
	 */
	public static function provideChildren(): iterable
	{
		$probe = 'TreeProbeChild';

		yield 'added in the constructor' => [TreeOwner::class, 'added', $probe . ' happens'];
		yield 'assigned in the constructor' => [TreeOwner::class, 'assigned', 'TreeLeaf happens'];
		yield 'added on some paths' => [TreeOwner::class, 'conditional', $probe . ' maybe'];
		yield 'removed' => [TreeOwner::class, 'removed', ' maybe'];
		yield 'unset' => [TreeOwner::class, 'unset', ' maybe'];
		yield 'the factory' => [TreeOwner::class, 'grid', $probe . ' happens'];
		yield 'the override on the asking class' => [TreeOwnerChild::class, 'grid', 'TreeOtherChild happens'];
		yield 'every return, none of a closure' => [TreeOwner::class, 'either', 'TreeOtherChild,' . $probe . ' happens'];
		yield 'the declared class of an unknown object' => [TreeOwner::class, 'declared', 'TreeLeaf happens'];
		yield 'a factory reading another child' => [TreeOwner::class, 'reader', $probe . ' happens'];
		yield 'a cycle of factories' => [TreeOwner::class, 'cycleA', $probe . ' happens'];
		yield 'a factory reading its own child' => [TreeOwner::class, 'loop', $probe . ' happens'];
		yield 'the other end of the cycle' => [TreeOwner::class, 'cycleB', 'TreeOtherChild happens'];
		yield 'a child the factory adds' => [TreeOwner::class, 'nested-inner', 'TreeLeaf happens'];
		yield 'a factory of the child' => [TreeOwner::class, 'nested-deep', 'TreeLeaf happens'];
		yield 'removed where the container is in sight' => [TreeOwner::class, 'pruned-removed', ' maybe, never unless added later'];
		yield 'unset where the container is in sight' => [TreeOwner::class, 'pruned-unset', ' maybe, never unless added later'];
		yield 'kept where the container is in sight' => [TreeOwner::class, 'pruned-kept', 'TreeLeaf happens'];
		yield 'added to each iterated child, maybe none' => [TreeOwner::class, 'swept-inner-mark', 'TreeLeaf maybe'];
		yield 'no factory on a container in sight' => [TreeOwner::class, 'pruned-nope', ' maybe, never unless added later'];
		yield 'a factory adding the child itself' => [TreeOwner::class, 'selfAdding', 'TreeLeaf happens'];
		yield 'a child added under a dynamic name' => [TreeOwner::class, 'dynamic-x', ' maybe'];
		yield 'no factory, not added' => [TreeOwner::class, 'nope', ' maybe'];
		yield 'added by a vendor helper handing the name on' => [TreeForm::class, 'title', 'TextInput happens'];
		yield 'assigned on a form container' => [TreeForm::class, 'code', 'TextInput happens'];
		yield 'a form factory' => [TreeFactoryForm::class, 'title', 'TextInput happens'];
		yield 'a factory on the receiver of a fluent call' => [TreeFactoryForm::class, 'box-kind', 'SelectBox happens'];
		yield 'the container a factory adds' => [TreeFactoryForm::class, 'box', 'Container happens'];
		yield 'the protection' => [TreeFactoryForm::class, '_token_', 'CsrfProtection happens'];
		yield 'a factory given a dynamic name' => [TreeFactoryForm::class, 'other', ' maybe'];
		yield 'an overriding factory' => [TreeOverridingFactoryForm::class, 'title', 'TreeTextInput happens'];
		yield 'the vendor factory on the form overriding another' => [
			TreeOverridingFactoryForm::class,
			'box',
			'Container happens',
		];

		yield 'what a static call returns' => [TreeMadeOwner::class, 'static-leaf', 'TreeLeaf happens'];
		yield 'what a call on a local returns' => [TreeMadeOwner::class, 'local-extra', 'TreeLeaf happens'];
		yield 'what a generated factory constructs' => [TreeMadeOwner::class, 'generated-leaf', 'TreeLeaf happens'];
		yield 'a child added through an array literal read by key' => [TreeMadeOwner::class, 'stored-late', 'TreeLeaf happens'];
		yield 'a child added through an array literal iterated' => [TreeMadeOwner::class, 'iterated-late', ' maybe'];
		yield 'a child added to a returned array destructured' => [
			TreeMadeOwner::class,
			'destructured-late',
			'TreeLeaf happens',
		];

		yield 'a returned array handed on' => [TreeMadeOwner::class, 'passed-late', ' maybe'];

		yield 'a returned array kept in a local' => [TreeMadeOwner::class, 'handedOn', 'TreeBuilt happens'];
		yield 'the class a generated factory constructs' => [TreeMadeOwner::class, 'generated', 'TreeBuilt happens'];

		yield 'the vendor factory of a container the form does not override' => [
			TreeOverridingFactoryForm::class,
			'box-inner',
			'TextInput happens',
		];
	}

	/**
	 * @param class-string $owner
	 *
	 * @dataProvider provideChildren
	 */
	public function testTheChildOfAPath(string $owner, string $path, string $expected): void
	{
		$answer = self::children()->childOf($owner, $path);
		self::assertNotNull($answer);
		$classes = [];
		foreach ($answer->getClasses() as $class) {
			$classes[] = substr($class, (int) strrpos($class, '\\') + 1);
		}

		$later = $answer->getInstanceClasses() === []
			? ''
			: ', ' . $answer->getPresenceIfClosed() . ' unless added later';
		self::assertSame($expected, implode(',', $classes) . ' ' . $answer->getPresence() . $later);
	}

	public function testAFieldStoredIntoAChildTheTraceDoesNotKnowIsKeptOnIt(): void
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$summaries = self::getContainer()->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$composer = new Composer(
			$reflectionProvider,
			$summaries,
			new CallResolver(),
			VendorBoundary::ofPaths([__DIR__ . '/Fixtures']),
			new ComponentTreeTraceHooks($reflectionProvider, new NetteModel()),
			$reflectionProvider->getClass(TreeOwner::class),
		);
		$flow = $composer->invokeNamed(
			'appendToAnUnknownChild',
			[new PathState([], ComponentTreeState::empty()->withParent(ValueId::ENTRY))],
		);

		$fields = [];
		foreach ($flow->states(Flow::NEXT) as $state) {
			foreach ($state->getHeap() as $object => $held) {
				if (ValueId::isCore($object)) {
					continue;
				}

				foreach ($held as $field => $_) {
					$fields[] = $object . '->' . $field;
				}
			}
		}

		self::assertSame(['cmp:' . ValueId::ENTRY . '/declared->onReload'], $fields);
	}

	public function testTracesSharingTheDeclaredClassesOfMethodsEachAskTheScopeOfAFunction(): void
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$types = new class implements ExpressionTypes {

			public int $asked = 0;

			/**
			 * @param list<string> $readSet
			 */
			public function typeOf(Expr $expr, Frame $frame, array &$readSet): Type
			{
				$this->asked++;
				$readSet[] = $frame->getFile();

				return new ObjectType(TreeOwner::class);
			}

		};
		$owner = $reflectionProvider->getClass(TreeOwner::class);
		$variable = new Variable('leaf');
		$function = new Function_('built');
		$method = new ClassMethod(
			'built',
			['params' => [new Param($variable, null, new FullyQualified(TreeOwner::class))]],
		);
		$inFunction = new Frame($owner, $owner, 'built', __FILE__, 'function', $function, null, null, 'built()');
		$inMethod = new Frame($owner, $owner, 'built', __FILE__, 'method', $method);
		$memo = new DeclarationMemo();
		$reads = [];
		foreach ([1, 2] as $asked) {
			$hooks = new ComponentTreeTraceHooks(
				$reflectionProvider,
				new NetteModel(),
				[],
				null,
				$memo,
				$types,
				VendorBoundary::ofPaths([__DIR__]),
			);
			$typed = $hooks->receiverClass($variable, $inFunction);
			self::assertNotNull($typed);
			self::assertSame(TreeOwner::class, $typed->getName());
			self::assertSame($asked, $types->asked, 'what the scope answers may rest on an open question');
			$declared = $hooks->receiverClass($variable, $inMethod);
			self::assertNotNull($declared);
			self::assertSame(TreeOwner::class, $declared->getName());
			$reads[] = $hooks->getReadFiles();
		}

		self::assertContains(__FILE__, $reads[0]);
		self::assertSame($reads[0], $reads[1], 'a shared answer brings the files it read');
	}

	public function testANameThatIsNoComponentPathHasNoAnswer(): void
	{
		self::assertNull(self::children()->childOf(TreeOwner::class, 'no such'));
	}

	public function testTheServiceIsTheTracedTree(): void
	{
		self::assertInstanceOf(
			TracedComponentChildren::class,
			self::getContainer()->getService('orisai.nette.component.children'),
		);
	}

	private static function children(): ComponentChildren
	{
		$summaries = self::getContainer()->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);

		return new TracedComponentChildren(
			self::getContainer()->getByType(ReflectionProvider::class),
			$summaries,
			[__DIR__ . '/Fixtures'],
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-test.neon'];
	}

}
