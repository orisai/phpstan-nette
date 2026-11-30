<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy;

use PhpParser\Node;
use PhpParser\Node\Expr\Closure;

final class LegacyVisibleAdds
{

	/**
	 * @param array<Node> $root
	 */
	public static function innermostClosure(array $root, int $position): ?Closure
	{
		$closures = LegacySyntaxMemo::of($root, self::class, static function () use ($root): array {
			$closures = [];
			LegacySyntaxMemo::walk($root, static function (Node $node) use (&$closures): void {
				if ($node instanceof Closure) {
					$closures[] = $node;
				}
			});

			return $closures;
		});
		$innermost = null;
		foreach ($closures as $closure) {
			if ($closure->getStartFilePos() <= $position && $closure->getEndFilePos() >= $position) {
				$innermost = $closure;
			}
		}

		return $innermost;
	}

}
