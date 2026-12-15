<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Fixtures\Rule;

use OriPhpstan\Nette\Latte\Runtime\Diag;

final class DiagShapesLogger
{

	public static function report(string $identifier, string $message): void
	{
	}

}

DiagShapesLogger::report('orisai.nette.latte.unknownMacro', 'Not a diagnostic.');
Diag::report('orisai.nette.latte.unknownMacro');
Diag::report('orisai.nette.latte.unknownMacro', message: 'Named.');
