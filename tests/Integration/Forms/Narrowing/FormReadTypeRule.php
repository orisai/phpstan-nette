<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use Nette\Forms\Container;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function in_array;
use function strtolower;

/**
 * Every form read of an analysis with its type: a literal child of a form container (`$c['x']`, `getComponent('x')`,
 * `offsetGet('x')`) and the values of a form container (`getValues()` and its siblings).
 *
 * @implements Rule<Expr>
 */
final class FormReadTypeRule implements Rule
{

	public const PREFIX = 'FORMREAD';

	private const VALUES = ['getvalues', 'getuntrustedvalues', 'getunsafevalues'];

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if ($node instanceof ArrayDimFetch && $node->dim instanceof String_) {
			return self::isForm($scope->getType($node->var))
				? [self::error(
					'offset',
					$node,
					$scope->getType($node),
				)]
				: [];
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| !self::isForm($scope->getType($node->var))
		) {
			return [];
		}

		$name = strtolower($node->name->toString());
		if (in_array($name, self::VALUES, true)) {
			return [self::error($name, $node, $scope->getType($node))];
		}

		if (
			in_array($name, ['getcomponent', 'offsetget'], true)
			&& isset($node->getArgs()[0])
			&& $node->getArgs()[0]->value instanceof String_
		) {
			return [self::error($name, $node, $scope->getType($node))];
		}

		return [];
	}

	public static function isForm(Type $type): bool
	{
		return (new ObjectType(Container::class))->isSuperTypeOf($type)->yes();
	}

	public static function error(string $kind, Node $node, Type $type): IdentifierRuleError
	{
		$message = self::PREFIX . '|' . $kind . '|' . $node->getStartFilePos() . '-' . $node->getEndFilePos() . '|'
			. $type->describe(VerbosityLevel::precise());

		return RuleErrorBuilder::message($message)->identifier('tests.formRead')->build();
	}

}
