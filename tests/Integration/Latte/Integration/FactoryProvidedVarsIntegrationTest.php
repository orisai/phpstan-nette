<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function array_map;
use function dirname;
use function explode;
use function implode;
use function preg_replace;
use function rtrim;
use function str_replace;
use function strpos;
use const PHP_BINARY;

/**
 * The factory-provided scope against a real spawned analysis: the variables it provides change the findings, in both
 * directions.
 *
 * @group latte2
 */
final class FactoryProvidedVarsIntegrationTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const WIRED_CONTAINER_LOADER = __DIR__ . '/../../../Unit/Latte/Includes/Fixtures/factory-vars-wired-container-loader.php';

	private const ORPHAN_MESSAGE = 'No analysable render, include or layout path reaches this template file.';

	/** A createTemplate() override calling the factory without the control. */
	private const STANDALONE_FACTORY_MEMBERS = "\tpublic Nette\\Bridges\\ApplicationLatte\\TemplateFactory \$templateFactory;\n\n"
		. "\tprotected function createTemplate(?string \$class = null): Nette\\Application\\UI\\Template\n"
		. "\t{\n"
		. "\t\treturn \$this->templateFactory->createTemplate();\n"
		. "\t}\n\n";

	/**
	 * A store-linked template stops reporting the factory variables on the first run, $control definitely non-null, and
	 * run 2 reports the same.
	 */
	public function testStoreLinkedTemplateStopsReportingTheFactoryVariables(): void
	{
		$this->withCorpus(function (string $projectRoot, string $srcDir, string $relSrc, string $storeDir): void {
			$tmpDir = dirname($srcDir) . '/pstmp';

			// 3.2 types the dependency keys and $presenter, which the factory is not known to write, so they are possibly
			// undefined rather than null, and never null where defined.
			$expected = self::typedDefaultTemplate()
				? self::possiblyUndefined($relSrc, 1, 'user', 'Nette\\Security\\User')
					. self::possiblyUndefined($relSrc, 2, 'baseUrl', 'string')
					. self::possiblyUndefined($relSrc, 3, 'basePath', 'string')
					. "$relSrc/tpl.latte:5:Strict comparison using === between "
					. "Nette\\Application\\UI\\Control and null will always evaluate to false.\n"
					. self::possiblyUndefined($relSrc, 6, 'presenter', 'Nette\\Application\\IPresenter')
					. "$relSrc/tpl.latte:7:Undefined variable: \$undefinedVar\n"
					. self::possiblyUndefined($relSrc, 8, 'user', 'Nette\\Security\\User')
				: "$relSrc/tpl.latte:5:Strict comparison using === between "
					. "Nette\\Application\\UI\\Control and null will always evaluate to false.\n"
					. "$relSrc/tpl.latte:7:Undefined variable: \$undefinedVar\n";

			self::assertSame(
				$expected,
				$this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir, null)['output'],
				'run 1 must already clear exactly the five claimed variables, off the index it built itself',
			);

			self::assertSame(
				$expected,
				$this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir, null)['output'],
				'run 2 must find exactly what run 1 found',
			);
		});
	}

	/**
	 * A renderer calling the factory standalone gives no control: the control variables are null on nette/application
	 * 3.1 and undefined from 3.2.
	 */
	public function testStandaloneFactoryRendererProvidesTheControlAxisAsNull(): void
	{
		$this->withCorpus(
			function (string $projectRoot, string $srcDir, string $relSrc, string $storeDir): void {
				$tmpDir = dirname($srcDir) . '/pstmp-standalone';
				$this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir, null);

				// 3.2: a key certainly unwritten is a typed, uninitialized property - undefined, not null; one possibly
				// unwritten is possibly undefined.
				self::assertSame(
					self::typedDefaultTemplate()
						? self::possiblyUndefined($relSrc, 1, 'user', 'Nette\\Security\\User')
							. self::possiblyUndefined($relSrc, 2, 'baseUrl', 'string')
							. self::possiblyUndefined($relSrc, 3, 'basePath', 'string')
							. "$relSrc/tpl.latte:5:Undefined variable: \$control\n"
							. "$relSrc/tpl.latte:6:Undefined variable: \$presenter\n"
							. "$relSrc/tpl.latte:7:Undefined variable: \$undefinedVar\n"
							. self::possiblyUndefined($relSrc, 8, 'user', 'Nette\\Security\\User')
						: "$relSrc/tpl.latte:7:Undefined variable: \$undefinedVar\n",
					$this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir, null)['output'],
					'a standalone factory call must still provide both axis variables, as the nulls they really are',
				);
			},
			null,
			true,
		);
	}

	/**
	 * A container wiring the user makes $user present and of the wired class, so the nullability error of the unwired
	 * scope goes.
	 */
	public function testWiredContainerRemovesTheNullabilityErrorTheUnwiredScopeProduces(): void
	{
		$this->withCorpus(
			function (string $projectRoot, string $srcDir, string $relSrc, string $storeDir): void {
				$unwiredTmp = dirname($srcDir) . '/pstmp-unwired';
				$this->spawn($projectRoot, $srcDir, $unwiredTmp, $storeDir, null);

				self::assertSame(
					self::typedDefaultTemplate()
						? "$relSrc/use.latte:1:Variable \$user might not be defined.\n"
							. "$relSrc/use.latte:2:Call to an undefined method Nette\\Security\\User::fixtureOnlyMember().\n"
							. "$relSrc/use.latte:2:Variable \$user might not be defined.\n"
						: "$relSrc/use.latte:1:Cannot call method isLoggedIn() on Nette\\Security\\User|null.\n"
							. "$relSrc/use.latte:2:Cannot call method fixtureOnlyMember() on Nette\\Security\\User|null.\n",
					$this->spawn($projectRoot, $srcDir, $unwiredTmp, $storeDir, null)['output'],
					'no container: the scope is honest about the vendor signature and reports the nullability',
				);

				$wiredTmp = dirname($srcDir) . '/pstmp-wired';
				$this->spawn($projectRoot, $srcDir, $wiredTmp, $storeDir, self::WIRED_CONTAINER_LOADER);

				self::assertSame(
					"\n",
					$this->spawn($projectRoot, $srcDir, $wiredTmp, $storeDir, self::WIRED_CONTAINER_LOADER)['output'],
					'wired container: $user is definitely present and carries the wired class, so both calls resolve',
				);
			},
			"{if \$user->isLoggedIn()}a{/if}\n{if \$user->fixtureOnlyMember()}b{/if}\n",
		);
	}

	/** PHPStan compares the type a possibly undefined variable has where it is defined, which is never null. */
	private static function possiblyUndefined(string $relSrc, int $line, string $name, string $type): string
	{
		return "$relSrc/tpl.latte:$line:Strict comparison using === between $type and null will always evaluate to false.\n"
			. "$relSrc/tpl.latte:$line:Variable \$$name might not be defined.\n";
	}

	private static function typedDefaultTemplate(): bool
	{
		return InstalledVersionsGuard::satisfies('nette/application', '>=3.2');
	}

	/**
	 * @param callable(string, string, string, string): void $test
	 */
	private function withCorpus(
		callable $test,
		?string $useTemplate = null,
		bool $standaloneFactoryRenderer = false
	): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = TempDirectory::inProject('latte-factory-vars-integration');
		$srcDir = $scratch . '/src';
		$relSrc = str_replace($projectRoot . '/', '', $srcDir);
		// Outside the analysed paths, as the default under %tmpDir% is.
		$storeDir = $scratch . '/discovery';

		try {
			FileSystem::write(
				$srcDir . '/ScratchFactoryRenderer.php',
				"<?php declare(strict_types = 1);\n\n"
				. "/**\n"
				. " * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template\n"
				. " */\n"
				. "final class ScratchFactoryRenderer extends Nette\\Application\\UI\\Control\n"
				. "{\n\n"
				. ($standaloneFactoryRenderer ? self::STANDALONE_FACTORY_MEMBERS : '')
				. "\tpublic function render(): void\n"
				. "\t{\n"
				. "\t\t\$this->template->setFile(__DIR__ . '/" . ($useTemplate === null ? 'tpl' : 'use') . ".latte');\n"
				. "\t\t\$this->template->render();\n"
				. "\t}\n\n"
				. "}\n",
			);

			$templates = $useTemplate === null
				? [
					'tpl.latte' => "{if \$user === null}u{/if}\n"
						. "{if \$baseUrl === null}b{/if}\n"
						. "{if \$basePath === null}p{/if}\n"
						. "{if \$flashes === []}f{/if}\n"
						. "{if \$control === null}c{/if}\n"
						. "{if \$presenter === null}r{/if}\n"
						. "{\$undefinedVar}\n"
						. "{block probe}{if \$user === null}bu{/if}{/block}\n",
				]
				: ['use.latte' => $useTemplate];

			foreach ($templates as $basename => $source) {
				FileSystem::write($srcDir . '/' . $basename, $source);
			}

			// Every template's store file exists BEFORE run 1 (mirrors the pre-analysis index build):
			// the template->store-class dependency edge must be baked into the cold parse before any
			// record change can propagate through it.
			DiscoveryStore::bootstrap(
				$storeDir,
				array_map(static fn (string $basename): string => "$relSrc/$basename", array_keys($templates)),
			);

			$test($projectRoot, $srcDir, $relSrc, $storeDir);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * @return array{output: string, diagnostics: string}
	 */
	private function spawn(
		string $projectRoot,
		string $srcDir,
		string $tmpDir,
		string $storeDir,
		?string $containerLoaderFile
	): array
	{
		$parameters = [
			'orisai.nette.latte.discovery.enabled' => true,
			'orisai.nette.latte.discovery.storePath' => $storeDir,
		];
		if ($containerLoaderFile !== null) {
			$parameters['orisai.nette.latte.templateFactoryContainerLoader'] = $containerLoaderFile;
		}

		$isolated = LattePhpstanConfig::create(self::REAL_CONFIG_PATH, [$srcDir], $tmpDir, $parameters);

		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				'-vv',
				'-c',
				$isolated->getConfigPath(),
			],
			$projectRoot,
		);
		$process->run();

		$rawOutput = preg_replace('/ \[identifier=[^\]]+\]$/m', '', $process->getOutput());

		return [
			'output' => $this->normalize($rawOutput ?? $process->getOutput(), $projectRoot),
			'diagnostics' => $process->getErrorOutput(),
		];
	}

	private function normalize(string $raw, string $projectRoot): string
	{
		// The orphan verdict is dropped: the store starts empty and the writer links the template during the measured
		// runs.
		$lines = [];
		foreach (explode("\n", str_replace($projectRoot . '/', '', $raw)) as $line) {
			$line = rtrim($line);
			if ($line === '' || strpos($line, self::ORPHAN_MESSAGE) !== false) {
				continue;
			}

			$lines[] = $line;
		}

		return implode("\n", $lines) . "\n";
	}

}
