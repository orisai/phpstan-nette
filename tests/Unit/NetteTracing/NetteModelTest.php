<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\PathState;
use PhpParser\Node\Expr;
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
		yield 'action parameter' => ["\$this->getParameter('action') === 'list'", true];
		yield 'action parameter by its constant' => ["\$this->getParameter(self::ActionKey) !== 'list'", false];
		yield 'offset of the parameters' => ["\$this->getParameters()['action'] === 'detail'", false];
		yield 'offset of params' => ["'list' == \$this->params[Presenter::ACTION_KEY]", true];
		yield 'parameter of the request' => ["\$this->getRequest()->getParameter('action') === 'list'", null];
		yield 'parameters of the request' => ["\$this->getRequest()->getParameters()['action'] === 'list'", null];
		yield 'action parameter in_array' => ["in_array(\$this->getParameter('action'), ['detail', 'list'])", true];
		yield 'action parameter in_array miss' => ["in_array(\$this->getParameter('action'), ['detail'])", false];
		yield 'another parameter' => ["\$this->getParameter('format') === 'list'", null];
		yield 'parameter of another receiver' => ["\$other->getParameter('action') === 'list'", null];
		yield 'parameter of another request' => ["\$this->getRequest(\$x)->getParameter('action') === 'list'", null];
		yield 'offset of other parameters' => ["\$other->params['action'] === 'list'", null];
		yield 'other offset' => ["\$this->getParameters()['format'] === 'list'", null];
	}

	/**
	 * @return iterable<string, array{string, string, bool|null}>
	 */
	public static function provideRequestActionConditions(): iterable
	{
		yield 'default' => ['default', "\$this->getParameter('action') === 'default'", null];
		yield 'empty' => ['default', "\$this->getParameter('action') == ''", null];
		yield 'zero' => ['default', "\$this->getParameter('action') == '0'", null];
		yield 'another action' => ['default', "\$this->getParameter('action') === 'list'", false];
		yield 'in_array with default' => ['default', "in_array(\$this->getParameter('action'), ['list', 'default'])", null];
		yield 'in_array without default' => ['default', "in_array(\$this->getParameter('action'), ['list'])", false];
		yield 'numeric' => ['10', "\$this->getParameter('action') == '1e1'", null];
		yield 'numeric and a name' => ['10', "\$this->getParameter('action') === 'list'", false];
	}

	/**
	 * A request of the default action may leave the parameter out, Nette reads a missing key as `default`; numeric
	 * names may equal loosely.
	 *
	 * @dataProvider provideRequestActionConditions
	 */
	public function testTheActionParameterIsDecidedWhereNoValueOfTheRequestMayDiffer(
		string $action,
		string $condition,
		?bool $expected
	): void
	{
		$state = self::state()->withVar(NetteModel::VAR_REQUEST_ACTION, $action);

		self::assertSame($expected, (new NetteModel())->condition(self::expression($condition), $state));
	}

	/**
	 * @return iterable<string, array{string, bool|null}>
	 */
	public static function provideParameterWrites(): iterable
	{
		yield 'the action' => ["\$this->params['action'] = 'detail';", null];
		yield 'the action by its constant' => ['$this->params[self::ActionKey] = $x;', null];
		yield 'an unknown key' => ['$this->params[$key] = 1;', null];
		yield 'all of them' => ['$this->params = $x;', null];
		yield 'joined' => ['$this->params += $x;', null];
		yield 'by reference' => ['$this->params = &$x;', null];
		yield 'in another assignment' => ['$y = $this->params = $x;', null];
		yield 'removed' => ["unset(\$x, \$this->params['action']);", null];
		yield 'another key' => ["\$this->params['id'] = 1;", true];
		yield 'below another key' => ["\$this->params['id']['action'] = 1;", true];
		yield 'another object' => ["\$other->params['action'] = 'detail';", true];
		yield 'another property' => ['$this->values = $x;', true];
		yield 'a call' => ['$this->params($x);', true];
		yield 'no expression' => ['return;', true];
	}

	/**
	 * @dataProvider provideParameterWrites
	 */
	public function testAWriteOfTheParametersLeavesTheActionParameterUnknown(string $code, ?bool $expected): void
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse('<?php ' . $code) ?? [];

		self::assertSame($expected, (new NetteModel())->condition(
			self::expression("\$this->getParameter('action') === 'list'"),
			NetteModel::afterStatement($stmts[0], self::state()),
		));
	}

	public function testTheActionParameterIsNotKnownOutsideALifecycle(): void
	{
		$condition = self::expression("\$this->getParameter('action') === 'list'");

		self::assertNull(
			(new NetteModel())->condition($condition, self::state()->withoutVar(NetteModel::VAR_REQUEST_ACTION)),
		);
		self::assertNull(
			(new NetteModel())->condition(
				$condition,
				self::state()->withVar(NetteModel::VAR_REQUEST_ACTION, Lifecycle::UNKNOWN_ACTION),
			),
		);
	}

	private static function expression(string $code): Expr
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse('<?php ' . $code . ';');
		self::assertNotNull($stmts);
		$stmt = $stmts[0];
		self::assertInstanceOf(Expression::class, $stmt);

		return $stmt->expr;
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

	/**
	 * Each may send a response or let the request run on: both are paths.
	 *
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
			[NetteModel::VAR_ACTION => 'list', NetteModel::VAR_VIEW => 'grid', NetteModel::VAR_REQUEST_ACTION => 'list'],
			new class implements DomainState {

				public function joinedWith(DomainState $other, string $reason): DomainState
				{
					return $this;
				}

			},
		);
	}

}
