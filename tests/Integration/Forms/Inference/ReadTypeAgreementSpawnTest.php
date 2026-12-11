<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function in_array;
use function is_array;
use function json_decode;
use function str_replace;
use function strpos;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

// Every read of a container child in the Forms fixtures FormShapeUnknownAccessRule reports as certainly missing at the
// read is PHPStan's error type, and no other read is (ReadTypeAgreementRule): one decision gives both, so PHPStan reports
// nothing on what follows such a read, and an error type never hides an error no finding names.
final class ReadTypeAgreementSpawnTest extends BaseTestCase
{

	private const FOLLOW_UPS = [
		'method.notFound',
		'offsetAccess.nonOffsetAccessible',
		'offsetAccess.notFound',
		'property.notFound',
	];

	public function testEveryCertainlyMissingReadIsTypedAsAnErrorAndNoOther(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The findings are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 4);
		$isolated = IsolatedPhpstanConfig::create($root . '/tests/Unit/Forms/Inference/read-type-agreement.neon');
		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--error-format=json',
					'--memory-limit=2048M',
					'-c',
					$isolated->getConfigPath(),
					$root . '/tests/Unit/Forms/Component/Fixtures/DumpType',
					$root . '/tests/Unit/Forms/Inference/Fixtures',
				],
				$root,
			);
			$process->setTimeout(600.0);
			$process->run();
			$result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
		} finally {
			$isolated->cleanup();
		}

		self::assertIsArray($result, $process->getErrorOutput());
		$agreed = [];
		$disagreed = [];
		$followUps = [];
		foreach ($result['files'] as $file => $data) {
			$file = str_replace($root . '/tests/', '', (string) $file);
			foreach (is_array($data['messages']) ? $data['messages'] : [] as $message) {
				$at = $file . ':' . $message['line'];
				$identifier = $message['identifier'] ?? '';
				if ($identifier === 'tests.readTypeAgreed') {
					$agreed[$at] = true;
				} elseif ($identifier === 'tests.readTypeDisagreed') {
					$disagreed[] = $at . ' ' . $message['message'];
				} elseif (
					in_array($identifier, self::FOLLOW_UPS, true)
					&& strpos($message['message'], 'Nette\ComponentModel\IComponent') !== false
				) {
					$followUps[$at][] = $message['message'];
				}
			}
		}

		self::assertSame([], $disagreed);
		self::assertCount(118, $agreed);
		$doubled = [];
		foreach ($followUps as $at => $messages) {
			if (isset($agreed[$at])) {
				$doubled[$at] = $messages;
			}
		}

		self::assertSame([], $doubled);
	}

}
