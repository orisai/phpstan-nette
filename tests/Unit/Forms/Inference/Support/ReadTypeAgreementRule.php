<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Support;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Forms\Rule\ExistenceCheckHop;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use function in_array;
use function sprintf;
use function strtolower;

// Reports each read of a child of a container FormShapeUnknownAccessRule reports as certainly missing at the read (or
// FormExistenceCheckConstantRule as a hop of an existence check never held), and each such read whose certain finding
// and error type disagree: one without the other.

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class ReadTypeAgreementRule implements MultipleNodeTypesRule
{

	private const CERTAIN = [
		'orisai.nette.component.noSuchComponent',
		'orisai.nette.component.shapeInvalidComponentName',
	];

	private FormShapeUnknownAccessRule $rule;

	private ExistenceCheckHop $hop;

	public function __construct(FormShapeUnknownAccessRule $rule, ReflectionProvider $reflectionProvider)
	{
		$this->rule = $rule;
		$this->hop = new ExistenceCheckHop($reflectionProvider);
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function getNodeTypes(): array
	{
		return [ArrayDimFetch::class, MethodCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			$node instanceof MethodCall
			&& (!$node->name instanceof Identifier
				|| !in_array(strtolower($node->name->toString()), ['getcomponent', 'offsetget'], true))
		) {
			return [];
		}

		if (
			!($node instanceof ArrayDimFetch || $node instanceof MethodCall)
			|| (new ObjectType(IContainer::class))->isSuperTypeOf($scope->getType($node->var))->no()
		) {
			return [];
		}

		$certain = $node instanceof ArrayDimFetch && $this->hop->neverHeld($node, $scope);
		foreach ($this->rule->processNode($node, $scope) as $error) {
			$certain = $certain || in_array($error->getIdentifier(), self::CERTAIN, true);
		}

		$type = $scope->getType($node);
		$errorTyped = $type instanceof ErrorType;
		if (!$certain && !$errorTyped) {
			return [];
		}

		return [
			RuleErrorBuilder::message(
				$certain === $errorTyped
					? 'Certainly missing, typed as an error.'
					: sprintf(
						$certain ? 'Certainly missing, typed %s.' : 'Typed %s without a certain finding.',
						$type->describe(VerbosityLevel::precise()),
					),
			)
				->identifier($certain === $errorTyped ? 'tests.readTypeAgreed' : 'tests.readTypeDisagreed')
				->build(),
		];
	}

}
