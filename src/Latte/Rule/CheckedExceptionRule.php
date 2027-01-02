<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use Nette\Application\LinkGenerator;
use Nette\Application\UI\Component;
use Nette\Application\UI\InvalidLinkException;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Latte\Throws\TemplateThrows;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\ThrowPoint;
use PHPStan\Node\MethodReturnStatementsNode;
use PHPStan\Rules\Rule;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function in_array;

/**
 * Reports the checked exceptions the code of a template throws and does not catch, in place of PHPStan's own rule.
 *
 * @implements Rule<MethodReturnStatementsNode>
 */
final class CheckedExceptionRule implements Rule
{

	private TemplateThrows $throws;

	private bool $linksChecked;

	public function __construct(ConfigurationGuard $guard, TemplateThrows $throws)
	{
		$guard->validate();
		$this->throws = $throws;
		$this->linksChecked = $guard->isLinkEnabled();
	}

	public function getNodeType(): string
	{
		return MethodReturnStatementsNode::class;
	}

	/**
	 * @param MethodReturnStatementsNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->throws->areReported() || !TemplatePath::is($scope->getFile())) {
			return [];
		}

		$findings = [];
		foreach ($node->getStatementResult()->getThrowPoints() as $point) {
			if (!$point->isExplicit()) {
				continue;
			}

			$line = $point->getNode()->getStartLine();
			$findings += [$line => []];
			$findings[$line] += $this->throws->findings(
				$this->thrownBy($point),
				$line,
				$node->getMethodReflection()->getName(),
				$scope,
			);
		}

		$errors = [];
		foreach ($findings as $byException) {
			$errors = [...$errors, ...array_values($byException)];
		}

		return $errors;
	}

	/** What the point throws without the exception of a link the links analysis checks: a valid link never throws it. */
	private function thrownBy(ThrowPoint $point): Type
	{
		return $this->isCheckedLink($point)
			? TypeCombinator::remove($point->getType(), new ObjectType(InvalidLinkException::class))
			: $point->getType();
	}

	private function isCheckedLink(ThrowPoint $point): bool
	{
		$call = $point->getNode();
		if (
			(!$call instanceof MethodCall && !$call instanceof NullsafeMethodCall)
			|| !$call->name instanceof Identifier
		) {
			return false;
		}

		$method = $call->name->toLowerString();
		if (!in_array($method, ['link', 'islinkcurrent'], true)) {
			return false;
		}

		$receiver = TypeCombinator::removeNull($point->getScope()->getType($call->var));
		if ($receiver instanceof NeverType) {
			return false;
		}

		if ((new ObjectType(Component::class))->isSuperTypeOf($receiver)->yes()) {
			return $method === 'link' || $this->linksChecked;
		}

		return $method === 'link'
			&& $this->linksChecked
			&& (new ObjectType(LinkGenerator::class))->isSuperTypeOf($receiver)->yes();
	}

}
