<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use PHPUnit\Runner\BeforeTestHook;
use function putenv;

final class CoverageTestIdExtension implements BeforeTestHook
{

	public function executeBeforeTest(string $test): void
	{
		// Symfony Process passes on only the variables in $_SERVER/$_ENV.
		putenv('COVERAGE_TEST_ID=' . $test);
		$_SERVER['COVERAGE_TEST_ID'] = $_ENV['COVERAGE_TEST_ID'] = $test;
	}

}
