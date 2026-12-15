<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function assert;
use function glob;

/**
 * The bail-outs of the component model: reads it answers with the declared type, kept out of the DumpType corpus the
 * benchmarks analyse.
 */
final class ComponentBailoutsDumpTypeTest extends BatchedDumpTypeTestCase
{

	/** @return list<string> */
	protected static function fixtureFiles(): array
	{
		$files = glob(__DIR__ . '/Fixtures/DumpTypeBailouts/*.php');
		assert($files !== false);

		return $files;
	}

	protected static function configFile(): string
	{
		return __DIR__ . '/component-bailouts.neon';
	}

	protected static function skipReason(string $fixture): ?string
	{
		if ($fixture === 'CmIteratorChildren.php' || $fixture === 'CmReplicatorReceiverReads.php') {
			return InstalledVersionsGuard::skipReason(['componentModel4'])
				?? InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		return null;
	}

}
