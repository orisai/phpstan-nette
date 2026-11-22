<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Parity;

use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_reverse;
use function count;
use function implode;
use function sort;
use function strtolower;

/**
 * Reports, for every read of a literal child path of `$this`, the type the analysis gives it today against the
 * component tree's answer, for ComponentTreeParityTest.
 *
 * @implements Rule<Expr>
 */
final class ComponentTreeParityRule implements Rule
{

	public const PREFIX = 'TREEPARITY';

	private ComponentChildren $children;

	public function __construct(ComponentChildren $children)
	{
		$this->children = $children;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$path = self::path($node);
		$class = $scope->getClassReflection();
		if ($path === null || $class === null || $scope->isInAnonymousFunction()) {
			return [];
		}

		$type = TypeCombinator::removeNull($scope->getType($node));
		$old = $type->getObjectClassNames();
		sort($old);
		$answer = $this->children->childOf($class->getName(), $path);
		$message = self::PREFIX . '|' . $path . '|'
			. ($old === [] ? $type->describe(VerbosityLevel::typeOnly()) : implode(',', $old)) . '|'
			. ($answer === null ? '-' : implode(',', $answer->getClasses()) . '|' . $answer->getPresence());

		return [RuleErrorBuilder::message($message)->identifier('tests.treeParity')->build()];
	}

	private static function path(Node $node): ?string
	{
		$segments = [];
		while (true) {
			if ($node instanceof ArrayDimFetch && $node->dim instanceof String_) {
				$segments[] = $node->dim->value;
				$node = $node->var;
			} elseif (
				$node instanceof MethodCall
				&& $node->name instanceof Identifier
				&& strtolower($node->name->toString()) === 'getcomponent'
				&& count($node->getArgs()) === 1
				&& $node->getArgs()[0]->value instanceof String_
			) {
				$segments[] = $node->getArgs()[0]->value->value;
				$node = $node->var;
			} else {
				break;
			}
		}

		return $segments !== [] && $node instanceof Variable && $node->name === 'this'
			? implode('-', array_reverse($segments))
			: null;
	}

}
