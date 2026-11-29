<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Debug;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function count;
use function ltrim;
use function strtolower;

/**
 * @implements Rule<FuncCall>
 *
 * @internal
 */
final class TraceDumpRule implements Rule
{

	private const FUNCTION = 'oriphpstan\nette\tracing\testing\dumptrace';

	private TraceDump $dump;

	public function __construct(TraceDump $dump)
	{
		$this->dump = $dump;
	}

	public function getNodeType(): string
	{
		return FuncCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$node->name instanceof Name
			|| $node->isPartialFunctionApplication()
			|| count($node->getArgs()) < 1
			|| strtolower(ltrim($node->name->toString(), '\\')) !== self::FUNCTION
		) {
			return [];
		}

		return [
			RuleErrorBuilder::message($this->dump->dump($node, $scope))
				->nonIgnorable()
				->identifier('orisai.nette.tracing.traceDump')
				->line($node->getStartLine())
				->build(),
		];
	}

}
