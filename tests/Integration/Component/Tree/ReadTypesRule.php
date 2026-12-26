<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use function implode;

/**
 * Reports the type and the native type of each offset, method call and variable, asked in a given order.
 *
 * @implements Rule<Expr>
 */
final class ReadTypesRule implements Rule
{

	public const IDENTIFIER = 'tests.readTypes';

	private bool $nativeFirst;

	public function __construct(bool $nativeFirst)
	{
		$this->nativeFirst = $nativeFirst;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$node instanceof Expr\ArrayDimFetch
			&& !$node instanceof Expr\MethodCall
			&& !$node instanceof Expr\Variable
		) {
			return [];
		}

		if ($this->nativeFirst) {
			$native = $scope->getNativeType($node);
			$type = $scope->getType($node);
		} else {
			$type = $scope->getType($node);
			$native = $scope->getNativeType($node);
		}

		return [
			RuleErrorBuilder::message(implode(' | ', [
				(new Standard())->prettyPrintExpr($node),
				$type->describe(VerbosityLevel::typeOnly()),
				$native->describe(VerbosityLevel::typeOnly()),
			]))->identifier(self::IDENTIFIER)->build(),
		];
	}

}
