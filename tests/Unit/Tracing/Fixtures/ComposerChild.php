<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures;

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
