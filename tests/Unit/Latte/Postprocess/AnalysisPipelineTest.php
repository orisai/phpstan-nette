<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Compile\CompileResult;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\PipelineFactory;

final class AnalysisPipelineTest extends BaseTestCase
{

	public function testFailedCompileDumpsNothingAndKeepsItsDiagnostic(): void
	{
		$parseError = new Diagnostic('orisai.nette.latte.parseError', 'Unexpected end.', 3);
		$pipeline = PipelineFactory::create();

		self::assertSame(
			'',
			$pipeline->dump(CompileResult::failure('LatteTpl_test', $parseError), self::declarations()),
		);
		self::assertSame([$parseError], $pipeline->getDiagnostics());
	}

	private static function declarations(): Declarations
	{
		return new Declarations(null, null, [], [], [], [], [], null, [], [], []);
	}

}
