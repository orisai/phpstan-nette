<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function in_array;
use function sprintf;
use function strtolower;

/**
 * Checks that an `@orisai-nette-latte-generic-render` names a parameter of a Latte template type the method renders or
 * passes on.
 *
 * @implements Rule<InClassMethodNode>
 */
final class GenericRenderAnnotationRule implements Rule
{

	public const IDENTIFIER = 'orisai.nette.latte.genericRender';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private GenericRenders $renders;

	public function __construct(GenericRenders $renders)
	{
		$this->renders = $renders;
	}

	public function getNodeType(): string
	{
		return InClassMethodNode::class;
	}

	/**
	 * @param InClassMethodNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$method = $node->getOriginalNode();
		$reflection = $node->getMethodReflection();
		$label = $reflection->getDeclaringClass()->getDisplayName() . '::' . $reflection->getName() . '()';
		$tags = $this->renders->tagsOf($method->getDocComment() === null ? null : $method->getDocComment()->getText());
		if ($tags === []) {
			$inheritedFrom = $this->renders->inheritedFrom($reflection);
			if ($inheritedFrom === null) {
				return [];
			}

			$tags = $this->renders->effectiveTagsOf($reflection);
			$label .= ' (inherited from ' . $inheritedFrom->describe() . ')';
		}

		$promoted = [];
		foreach ($method->params as $param) {
			if ($param->var instanceof Variable && $param->flags !== 0) {
				$promoted[] = $param->var->name;
			}
		}

		$errors = [];
		foreach ($tags as $name) {
			$message = self::signatureViolation($name, $reflection, $label);
			$tip = null;
			if (
				$message === null
				&& $name !== null
				&& $method->stmts !== null
				&& !self::rendersOrPasses($method->stmts, $name)
			) {
				$message = sprintf(
					'%s of %s names $%s, which it neither renders nor passes on.',
					GenericRenders::TAG,
					$label,
					$name,
				);
				$tip = in_array($name, $promoted, true)
					? 'A promoted parameter is kept in a property: the methods rendering it receive no template from their callers.'
					: null;
			}

			if ($message === null) {
				continue;
			}

			$builder = RuleErrorBuilder::message($message)
				->identifier(self::IDENTIFIER)
				->line($method->getStartLine());
			$errors[] = ($tip === null ? $builder : $builder->tip($tip))->build();
		}

		return $errors;
	}

	/**
	 * Why a tag naming the parameter does not fit the declaration of the method.
	 *
	 * @param string|null $name null for a tag naming none
	 */
	public static function signatureViolation(?string $name, MethodReflection $method, string $label): ?string
	{
		if ($name === null) {
			return sprintf('%s of %s names no parameter.', GenericRenders::TAG, $label);
		}

		foreach ($method->getVariants()[0]->getParameters() as $parameter) {
			if ($parameter->getName() !== $name) {
				continue;
			}

			$type = TypeCombinator::removeNull($parameter->getType());

			return $type->getObjectClassNames() !== [] && (new ObjectType(UiTemplate::class))->isSuperTypeOf(
				$type,
			)->yes()
				? null
				: sprintf(
					'%s of %s names $%s of type %s, which is not a Latte template.',
					GenericRenders::TAG,
					$label,
					$name,
					$parameter->getType()->describe(VerbosityLevel::typeOnly()),
				);
		}

		return sprintf('%s of %s names $%s, which it does not declare.', GenericRenders::TAG, $label, $name);
	}

	/**
	 * @param array<Node> $stmts
	 */
	private static function rendersOrPasses(array $stmts, string $name): bool
	{
		return (new NodeFinder())->findFirst($stmts, static function (Node $node) use ($name): bool {
			if (
				($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
				&& self::isVariable($node->var, $name)
				&& $node->name instanceof Identifier
				&& in_array(strtolower($node->name->toString()), self::RENDER_METHODS, true)
			) {
				return true;
			}

			if (!$node instanceof CallLike || $node->isPartialFunctionApplication()) {
				return false;
			}

			foreach ($node->getArgs() as $arg) {
				if (self::isVariable($arg->value, $name)) {
					return true;
				}
			}

			return false;
		}) !== null;
	}

	private static function isVariable(Node $node, string $name): bool
	{
		return $node instanceof Variable && $node->name === $name;
	}

}
