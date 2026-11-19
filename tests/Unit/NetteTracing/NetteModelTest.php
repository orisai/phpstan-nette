<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class NetteModelTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, bool|null}>
	 */
	public static function provideConditions(): iterable
	{
		yield 'property' => ["\$this->action === 'list'", true];
		yield 'getter' => ["\$this->getAction() == 'detail'", false];
		yield 'reversed' => ["'list' !== \$this->getAction()", false];
		yield 'view' => ["\$this->getView() === 'grid'", true];
		yield 'in_array' => ["in_array(\$this->getAction(), ['detail', 'list'], true)", true];
		yield 'in_array miss' => ["in_array(\$this->action, ['detail'])", false];
		yield 'not' => ["!(\$this->action === 'list')", false];
		yield 'and decided' => ["\$this->action === 'list' && \$x", null];
		yield 'and false' => ["\$this->action === 'detail' && \$x", false];
		yield 'or true' => ["\$this->action === 'list' || \$x", true];
		yield 'constant' => ['false', false];
		yield 'qualified action' => ["\$this->getAction(true) === 'list'", null];
		yield 'foreign receiver' => ["\$other->action === 'list'", null];
		yield 'unknown' => ['$x', null];
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideMayRespond(): iterable
	{
		yield 'canonicalize' => ['canonicalize'];
		yield 'lastModified' => ['lastModified'];
		yield 'restoreRequest' => ['restoreRequest'];
	}

	// Each may send a response or let the request run on: both are paths.

	/**
	 * @dataProvider provideMayRespond
	 */
	public function testACallThatMayRespondEndsAPathAndContinuesAnother(string $method): void
	{
		$state = self::state();
		$call = new MethodCall(new Variable('this'), new Identifier($method));

		$result = (new NetteModel())->boundaryCall(new ReflectionMethod(Presenter::class, $method), $call, $state);

		self::assertNotNull($result);
		self::assertSame(NetteModel::ABORT_RESPONSE, $result[0]);
		self::assertSame($state, $result[2] ?? null);
	}

	/**
	 * @dataProvider provideConditions
	 */
	public function testConditionsOnTheActionAndViewAreDecidedPerPath(string $condition, ?bool $expected): void
	{
		$state = self::state();

		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse('<?php ' . $condition . ';');
		self::assertNotNull($stmts);
		$stmt = $stmts[0];
		self::assertInstanceOf(Expression::class, $stmt);

		self::assertSame($expected, (new NetteModel())->condition($stmt->expr, $state));
	}

	private static function state(): PathState
	{
		return new PathState(
			[NetteModel::VAR_ACTION => 'list', NetteModel::VAR_VIEW => 'grid'],
			new class implements DomainState {

				public function joinedWith(DomainState $other, string $reason): DomainState
				{
					return $this;
				}

			},
		);
	}

}
