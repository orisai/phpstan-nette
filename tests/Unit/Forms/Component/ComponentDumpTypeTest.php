<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function assert;
use function glob;

final class ComponentDumpTypeTest extends BatchedDumpTypeTestCase
{

	/** @return list<string> */
	protected static function fixtureFiles(): array
	{
		$files = glob(__DIR__ . '/Fixtures/DumpType/*.php');
		assert($files !== false);

		return $files;
	}

	protected static function configFile(): string
	{
		return __DIR__ . '/component-real.neon';
	}

	protected static function skipReason(string $fixture): ?string
	{
		if ($fixture === 'MButtonOnSubmitArgument33.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'MFormSetMappedTypeUntrusted31.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '<3.2');
		}

		if ($fixture === 'MEventFiredFormSecond33.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'MEventFiredFormSecond31.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '<3.3');
		}

		if ($fixture === 'MEventFiredButtonSecond33.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'MEventFiredButtonSecond31.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '<3.3');
		}

		if ($fixture === 'HandlerSenderFormSecond33.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'MFormFixedValue332.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '>=3.3.2');
		}

		if ($fixture === 'MFormEnumRuleNarrows33.php' || $fixture === 'MFormEnumRuleCaseWithoutValue33.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'MFormUploads31.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '<3.2');
		}

		if ($fixture === 'MFormUploads32.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '>=3.2');
		}

		if ($fixture === 'MFormSetMappedTypeUntrusted32.php') {
			return InstalledVersionsGuard::unmetReason('nette/forms', '>=3.2');
		}

		if ($fixture === 'CmGetComponentsControls.php') {
			return InstalledVersionsGuard::unmetReason('nette/component-model', '~3.0.0')
				?? InstalledVersionsGuard::unmetReason('nette/forms', '<3.3');
		}

		if ($fixture === 'CmGetComponentsIterable.php') {
			return InstalledVersionsGuard::unmetReason('nette/component-model', '~3.2.0')
				?? InstalledVersionsGuard::unmetReason('nette/forms', '<3.3');
		}

		if ($fixture === 'CmGetComponentsContainersIterator.php') {
			return InstalledVersionsGuard::unmetReason('nette/component-model', '<3.2');
		}

		if ($fixture === 'CmGetComponentsContainersIterable.php') {
			return InstalledVersionsGuard::unmetReason('nette/component-model', '~3.2.0');
		}

		if ($fixture === 'CmGetComponentsContainersArray.php') {
			return InstalledVersionsGuard::skipReason(['componentModel4']);
		}

		if ($fixture === 'CmIteratorChildren.php' || $fixture === 'CmReplicatorReceiverReads.php') {
			return InstalledVersionsGuard::skipReason(['componentModel4'])
				?? InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		if ($fixture === 'CmGetComponentsArray.php') {
			return InstalledVersionsGuard::skipReason(['componentModel4'])
				?? InstalledVersionsGuard::unmetReason('nette/forms', '^3.3');
		}

		return null;
	}

}
