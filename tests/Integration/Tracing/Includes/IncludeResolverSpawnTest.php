<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function is_array;
use function json_decode;
use function ksort;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

// An include exposes to the domains only the locals its IncludeResolver answer names (FixtureIncludeResolver: those
// its targets spell), `this` standing for `$this`; an unanswered include exposes every local and `$this`, as without a
// resolver. Every domain reading the exposure follows it: a script's and a method's local form, a component factory's
// form, the component tree of a constructor, a template's variables and a component's attachment.
final class IncludeResolverSpawnTest extends BaseTestCase
{

	private const NAMESPACE = 'Tests\\OriPhpstan\\Nette\\Integration\\Tracing\\Includes\\Fixtures\\Classes\\';

	public function testAnIncludeExposesWhatItsAnswerNames(): void
	{
		self::assertSame([
			'Classes/IncludingAttachment.php:14 orisai.nette.component.unattachedParentAccess '
				. 'getPresenter() always throws Nette\\InvalidStateException here.',
			'Classes/IncludingAttachment.php:20 orisai.nette.component.unattachedParentAccess '
				. 'getPresenter() always throws Nette\\InvalidStateException here.',
			'Classes/IncludingAttachment.php:27 orisai.nette.component.possiblyUnattachedParentAccess '
				. 'getPresenter() may throw Nette\\InvalidStateException here.',
			'Classes/IncludingControl.php:19 dump IncludedChild',
			"Classes/IncludingControl.php:20 orisai.nette.component.noSuchComponent Component 'nope' does not exist on IncludingControl.",
			'Classes/IncludingControl.php:20 dump mixed~null',
			'Classes/IncludingPage.php:17 dump array{email: string}',
			'Classes/IncludingPage.php:18 dump *ERROR*',
			"Classes/IncludingPage.php:18 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Classes/IncludingPage.php:26 dump array{email: string}',
			'Classes/IncludingPage.php:27 dump *ERROR*',
			"Classes/IncludingPage.php:27 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Classes/IncludingPage.php:35 dump array{email: string, ...<string, mixed>}',
			'Classes/IncludingPage.php:36 dump Nette\\ComponentModel\\IComponent',
			"Classes/IncludingPage.php:36 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			'Classes/IncludingPage.php:59 dump array{email: string}',
			'Classes/IncludingPage.php:60 dump *ERROR*',
			"Classes/IncludingPage.php:60 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Classes/IncludingPage.php:65 dump array{email: string}',
			'Classes/IncludingPage.php:66 dump *ERROR*',
			"Classes/IncludingPage.php:66 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Classes/IncludingThisControl.php:19 dump IncludedChild',
			'Classes/IncludingThisControl.php:20 orisai.nette.component.possiblyNoSuchComponent '
				. "Component 'nope' may not exist on IncludingThisControl.",
			'Classes/IncludingThisControl.php:20 dump mixed~null',
			'Classes/templates/included.latte:1 variable.undefined Undefined variable: $missing',
			'Classes/templates/includedThis.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $missing might not be defined.',
			'Scripts/ConditionalNothing.php:12 dump array{email: string}',
			'Scripts/ConditionalNothing.php:13 dump *ERROR*',
			"Scripts/ConditionalNothing.php:13 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Scripts/ConditionalWrites.php:12 dump array{email: string, ...<string, mixed>}',
			'Scripts/ConditionalWrites.php:13 dump Nette\\ComponentModel\\IComponent',
			"Scripts/ConditionalWrites.php:13 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			'Scripts/ReadsNothing.php:10 dump Nette\\Forms\\Controls\\TextInput',
			'Scripts/ReadsNothing.php:11 dump array{email: string}',
			'Scripts/ReadsNothing.php:12 dump *ERROR*',
			"Scripts/ReadsNothing.php:12 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Scripts/SeveralTargetsNothing.php:9 dump array{email: string}',
			'Scripts/SeveralTargetsNothing.php:10 dump *ERROR*',
			"Scripts/SeveralTargetsNothing.php:10 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
			'Scripts/SeveralTargetsOneWrites.php:9 dump array{email: string, ...<string, mixed>}',
			'Scripts/SeveralTargetsOneWrites.php:10 dump Nette\\ComponentModel\\IComponent',
			"Scripts/SeveralTargetsOneWrites.php:10 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			'Scripts/Unresolved.php:9 dump array{email: string, ...<string, mixed>}',
			'Scripts/Unresolved.php:10 dump Nette\\ComponentModel\\IComponent',
			"Scripts/Unresolved.php:10 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
			'Scripts/WritesForm.php:9 dump Nette\\Forms\\Controls\\TextInput',
			'Scripts/WritesForm.php:10 dump array{email: string, ...<string, mixed>}',
			'Scripts/WritesForm.php:11 dump Nette\\ComponentModel\\IComponent',
			"Scripts/WritesForm.php:11 orisai.nette.component.possiblyNoSuchComponent Form component 'nope' may not exist.",
		], self::analyse(__DIR__ . '/Fixtures/includes.neon'));
	}

	public function testWithoutAResolverAnIncludeExposesTheWholeScope(): void
	{
		$findings = [];
		foreach (self::analyse(__DIR__ . '/Fixtures/includes-base.neon') as $line) {
			if (strpos($line, ' dump ') === false) {
				$findings[] = substr($line, 0, (int) strpos($line, ' ', (int) strpos($line, ' ') + 1));
			}
		}

		self::assertSame([
			'Classes/IncludingAttachment.php:14 orisai.nette.component.possiblyUnattachedParentAccess',
			'Classes/IncludingAttachment.php:20 orisai.nette.component.unattachedParentAccess',
			'Classes/IncludingAttachment.php:27 orisai.nette.component.possiblyUnattachedParentAccess',
			'Classes/IncludingControl.php:20 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingPage.php:18 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingPage.php:27 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingPage.php:36 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingPage.php:60 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingPage.php:66 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/IncludingThisControl.php:20 orisai.nette.component.possiblyNoSuchComponent',
			'Classes/templates/included.latte:1 orisai.nette.latte.possiblyUndefinedVariable',
			'Classes/templates/includedThis.latte:1 orisai.nette.latte.possiblyUndefinedVariable',
			'Scripts/ConditionalNothing.php:13 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/ConditionalWrites.php:13 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/ReadsNothing.php:12 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/SeveralTargetsNothing.php:10 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/SeveralTargetsOneWrites.php:10 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/Unresolved.php:10 orisai.nette.component.possiblyNoSuchComponent',
			'Scripts/WritesForm.php:11 orisai.nette.component.possiblyNoSuchComponent',
		], $findings);
	}

	/**
	 * @return list<string>
	 */
	private static function analyse(string $config): array
	{
		$root = dirname(__DIR__, 4);
		$isolated = IsolatedPhpstanConfig::create($config);
		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'-c',
					$isolated->getConfigPath(),
					'--error-format=json',
					'--no-progress',
					'--memory-limit=2048M',
				],
				$root,
			);
			$process->setTimeout(300.0);
			$process->run();
			$report = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
		} finally {
			$isolated->cleanup();
		}

		self::assertIsArray($report, $process->getErrorOutput());
		self::assertSame([], $report['errors'] ?? null);
		$files = $report['files'] ?? [];
		self::assertIsArray($files);
		ksort($files);
		$prefix = __DIR__ . '/Fixtures/';
		$lines = [];
		foreach ($files as $file => $result) {
			foreach (is_array($result) && is_array(
				$result['messages'] ?? null,
			) ? $result['messages'] : [] as $message) {
				$text = str_replace(self::NAMESPACE, '', (string) $message['message']);
				$lines[] = substr((string) $file, strlen($prefix)) . ':' . $message['line'] . ' ' . (
					$message['identifier'] === 'phpstan.dumpType'
						? 'dump ' . substr($text, strlen('Dumped type: '))
						: $message['identifier'] . ' ' . $text
				);
			}
		}

		return $lines;
	}

}
