<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Narrowing;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use function in_array;
use function strtolower;

/**
 * @implements Rule<Expr>
 */
final class ComponentReadTypeRule implements Rule
{

	public const PREFIX = 'READTYPE';

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!($node instanceof ArrayDimFetch && $node->dim instanceof String_) && !(
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& in_array(strtolower($node->name->toString()), ['getcomponent', 'offsetget'], true)
			&& isset($node->getArgs()[0])
			&& $node->getArgs()[0]->value instanceof String_
		)) {
			return [];
		}

		$message = self::PREFIX . '|' . $node->getStartFilePos() . '-' . $node->getEndFilePos() . '|' . $scope->getType(
			$node,
		)->describe(
			VerbosityLevel::precise(),
		);

		return [RuleErrorBuilder::message($message)->identifier('tests.readType')->build()];
	}

}
