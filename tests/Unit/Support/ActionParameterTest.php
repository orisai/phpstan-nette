<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Support\ActionParameter;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\PathState;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\If_;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class ActionParameterTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function provideConditions(): iterable
	{
		yield 'getParameter()' => ["\$this->getParameter('action') === 'list'", 1];
		yield 'constant' => ["'list' !== \$this->getParameter(self::ActionKey)", 1];
		yield 'old constant' => ["\$this->getParameter(Presenter::ACTION_KEY) == 'list'", 1];
		yield 'getParameters()' => ["\$this->getParameters()['action'] != 'list'", 1];
		yield 'params' => ["\$this->params['action'] === 'list'", 1];
		yield 'request' => ["\$this->getRequest()->getParameter('action') === 'list'", 1];
		yield 'parameters of the request' => ["\$this->getRequest()->getParameters()['action'] === 'list'", 1];
		yield 'in_array' => ["in_array(\$this->getParameter('action'), ['list', 'detail'], true)", 1];
		yield 'logic' => ["!(\$this->getParameter('action') === 'list') && (\$x || \$this->params['action'] === 'a')", 2];
		yield 'logical or' => ["\$this->getParameter('action') === 'list' or \$this->params['action'] === 'a'", 2];
		yield 'logical and' => ["\$this->getParameter('action') === 'list' and \$this->params['action'] !== 'a'", 2];
		yield 'another parameter' => ["\$this->getParameter('format') === 'list'", 0];
		yield 'another receiver' => ["\$presenter->getParameter('action') === 'list'", 0];
		yield 'another request' => ["\$this->getRequest(\$x)->getParameter('action') === 'list'", 0];
		yield 'request of another' => ["\$presenter->getRequest()->getParameter('action') === 'list'", 0];
		yield 'params of another' => ["\$presenter->params['action'] === 'list'", 0];
		yield 'another property' => ["\$this->state['action'] === 'list'", 0];
		yield 'another method' => ["\$this->getState()['action'] === 'list'", 0];
		yield 'the action' => ["\$this->action === 'list'", 0];
		yield 'no string' => ["\$this->getParameter('action') === \$x", 0];
		yield 'no key' => ["\$this->getParameter() === 'list'", 0];
		yield 'in_array of no strings' => ["in_array(\$this->getParameter('action'), [\$x])", 0];
		yield 'in_array with a key' => ["in_array(\$this->getParameter('action'), ['a' => 'list'])", 0];
		yield 'in_array without a list' => ["in_array(\$this->getParameter('action'), \$x)", 0];
		yield 'another function' => ["is_string(\$this->getParameter('action'))", 0];
		yield 'a call' => ["\$this->check(\$this->getParameter('action') === 'list')", 0];
	}

	/**
	 * A read is decided where the Nette tracing decides its condition.
	 *
	 * @dataProvider provideConditions
	 */
	public function testTheReadsOfConditionsTheTracingDecidesAreDecided(string $condition, int $decided): void
	{
		$statements = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			'<?php if (' . $condition . ') {} elseif (' . $condition . ') {}',
		);
		self::assertNotNull($statements);
		$if = $statements[0];
		self::assertInstanceOf(If_::class, $if);

		self::assertCount($decided * 2, ActionParameter::decidedReads($statements));
		self::assertSame($decided > 0, self::decides($if->cond));
	}

	private static function decides(Expr $condition): bool
	{
		$model = new NetteModel();
		$state = new PathState(
			['x' => null],
			new class implements DomainState {

				public function joinedWith(DomainState $other, string $reason): DomainState
				{
					return $this;
				}

			},
		);

		return $model->condition($condition, $state->withVar(NetteModel::VAR_REQUEST_ACTION, 'list'))
			!== $model->condition($condition, $state->withVar(NetteModel::VAR_REQUEST_ACTION, 'other'));
	}

}
