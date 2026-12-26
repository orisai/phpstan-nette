<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use function is_string;

final class WrittenVariables
{

	private function __construct()
	{
	}

	/**
	 * @return list<string> the variables an assignment to the target gives a value
	 */
	public static function of(Expr $target): array
	{
		$variables = $target instanceof Variable
			? [$target]
			: ($target instanceof List_ || $target instanceof Array_
				? (new NodeFinder())->findInstanceOf($target, Variable::class)
				: []);
		$names = [];
		foreach ($variables as $variable) {
			if (is_string($variable->name)) {
				$names[] = $variable->name;
			}
		}

		return $names;
	}

}
