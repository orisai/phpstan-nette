<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use function preg_replace;
use function trim;
use function ucfirst;

// The method Latte compiles a block to: its name with every run of non-word characters turned into one underscore
// (Latte 2 BlockMacros, Latte 3 PrintContext), so `{define column-value}` is `blockColumn_value()`.
final class BlockMethodName
{

	public static function of(string $blockName): string
	{
		return 'block' . ucfirst(trim((string) preg_replace('#\W+#', '_', $blockName), '_'));
	}

}
