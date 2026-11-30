<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Nette\ComponentModel\IComponent;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use function is_array;
use function sprintf;

// Marks an expression another expression directly calls a method on, reads an offset of or a property of, so a read of a
// child that does not exist can say what PHPStan reports next on its IComponent type (the doubled finding of a certainly
// missing component, follow-ups.md).
final class ReadFollowUpNodeVisitor extends NodeVisitorAbstract
{

	public const ATTRIBUTE = 'oriNetteReadFollowUp';

	public function enterNode(Node $node): ?Node
	{
		if (
			($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
			&& $node->name instanceof Identifier
		) {
			$node->var->setAttribute(self::ATTRIBUTE, ['method', $node->name->toString()]);
		} elseif ($node instanceof ArrayDimFetch) {
			$node->var->setAttribute(self::ATTRIBUTE, ['offset', '']);
		} elseif (
			($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch)
			&& $node->name instanceof Identifier
		) {
			$node->var->setAttribute(self::ATTRIBUTE, ['property', $node->name->toString()]);
		}

		return null;
	}

	// The sentence of a certainly missing child's tip naming PHPStan's own finding on the same line, which the read's
	// IComponent type causes.
	public static function tip(string $followUp): string
	{
		return sprintf(
			'PHPStan\'s own error on this line, %s, follows from this one: a read of a child no path holds is typed'
			. ' IComponent.',
			$followUp,
		);
	}

	// What PHPStan reports on the expression read as IComponent, where it is: a call of a method, an offset or a property
	// IComponent does not declare.
	public static function followUp(Expr $read, Scope $scope): ?string
	{
		$followUp = $read->getAttribute(self::ATTRIBUTE);
		$component = new ObjectType(IComponent::class);
		if (!$scope->getType($read)->equals($component)) {
			return null;
		}

		if ($followUp === ['offset', '']) {
			return 'the offset access on Nette\ComponentModel\IComponent';
		}

		if (!is_array($followUp)) {
			return null;
		}

		[$kind, $name] = $followUp;
		if ($kind === 'method' && !$component->hasMethod($name)->yes()) {
			return sprintf('the call of the undefined method Nette\ComponentModel\IComponent::%s()', $name);
		}

		if ($kind === 'property' && !$component->hasInstanceProperty($name)->yes()) {
			return sprintf('the access to the undefined property Nette\ComponentModel\IComponent::$%s', $name);
		}

		return null;
	}

}
