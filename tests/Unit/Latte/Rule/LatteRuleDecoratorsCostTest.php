<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteFixStrippingRule;
use OriPhpstan\Nette\Latte\Rule\LatteProvenanceTipRule;
use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;

final class LatteRuleDecoratorsCostTest extends BaseTestCase
{

	public function testEmptyInnerResultAsksNothingOfTheScope(): void
	{
		$scope = $this->createMock(MutatingScope::class);
		$scope->expects(self::never())->method('getFile');

		self::assertSame([], $this->decorated([])->processNode(new ConstFetch(new Name('true')), $scope));
	}

	public function testErrorsOfANonTemplateFileWithoutFixesAreReturnedAsTheyAre(): void
	{
		$error = RuleErrorBuilder::message('m')->identifier('test.id')->tip('t')->line(3)->build();
		$scope = $this->createMock(MutatingScope::class);
		$scope->expects(self::exactly(2))->method('getFile')->willReturn('/app/File.php');

		$errors = $this->decorated([$error])->processNode(new ConstFetch(new Name('true')), $scope);

		self::assertCount(1, $errors);
		self::assertSame($error, $errors[0]);
	}

	/**
	 * @param list<IdentifierRuleError> $errors
	 * @return LatteProvenanceTipRule<Node>
	 */
	private function decorated(array $errors): LatteProvenanceTipRule
	{
		$inner = new class ($errors) implements Rule {

			/** @var list<IdentifierRuleError> */
			private array $errors;

			/**
			 * @param list<IdentifierRuleError> $errors
			 */
			public function __construct(array $errors)
			{
				$this->errors = $errors;
			}

			public function getNodeType(): string
			{
				return Node::class;
			}

			public function processNode(Node $node, Scope $scope): array
			{
				return $this->errors;
			}

		};

		return new LatteProvenanceTipRule(
			new LatteFixStrippingRule($inner),
			new TemplateEdgeIndex(new LatteUniverse([], ''), TestAdapter::accessor()),
		);
	}

}
