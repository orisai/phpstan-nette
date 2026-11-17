<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;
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
	 * @dataProvider provideConditions
	 */
	public function testConditionsOnTheActionAndViewAreDecidedPerPath(string $condition, ?bool $expected): void
	{
		$state = new PathState(
			[NetteModel::VAR_ACTION => 'list', NetteModel::VAR_VIEW => 'grid'],
			new class implements DomainState {

				public function joinedWith(DomainState $other, string $reason): DomainState
				{
					return $this;
				}

			},
		);

		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse('<?php ' . $condition . ';');
		self::assertNotNull($stmts);
		$stmt = $stmts[0];
		self::assertInstanceOf(Expression::class, $stmt);

		self::assertSame($expected, (new NetteModel())->condition($stmt->expr, $state));
	}

}
