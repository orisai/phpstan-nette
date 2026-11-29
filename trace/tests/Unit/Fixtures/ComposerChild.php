<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Fixtures;

final class ComposerChild extends ComposerBase
{

	protected function hook(): void
	{
		mark('childHook');
	}

	protected static function lexical(): void
	{
		mark('childLexical');
	}

}
