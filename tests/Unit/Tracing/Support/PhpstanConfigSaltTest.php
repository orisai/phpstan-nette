<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use OriPhpstan\Nette\Tracing\Support\RuntimeOnlySymbols;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use PHPStan\DependencyInjection\Container;
use PHPStan\Php\PhpVersion;
use PHPStan\Reflection\BetterReflection\SourceStubber\ExtensionVersionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function function_exists;
use function getmypid;
use function sys_get_temp_dir;
use function uniqid;

// A parameter parametersNotInvalidatingCache names, at any depth, is no part of the salt; any other one is.
final class PhpstanConfigSaltTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testParametersNotInvalidatingTheCacheAreLeftOutAtAnyDepth(): void
	{
		$base = $this->salt(['custom' => ['editor' => 'a', 'level' => 1], 'top' => 'x']);

		self::assertSame($base, $this->salt(['custom' => ['editor' => 'b', 'level' => 1], 'top' => 'x']));
		self::assertSame($base, $this->salt(['custom' => ['editor' => 'a', 'level' => 1], 'top' => 'y']));
		self::assertNotSame($base, $this->salt(['custom' => ['editor' => 'a', 'level' => 2], 'top' => 'x']));
	}

	public function testARespelledSetOfPathsIsTheSameConfiguration(): void
	{
		$base = $this->salt([
			'paths' => [__DIR__, dirname(__DIR__)],
			'orisai' => ['nette' => ['latte' => ['firstPartyPaths' => [__DIR__]], 'testPaths' => [__DIR__]]],
		]);

		self::assertSame($base, $this->salt([
			'paths' => [__DIR__ . '/..', __DIR__, __DIR__],
			'orisai' => ['nette' => ['latte' => ['firstPartyPaths' => [__DIR__, __DIR__]], 'testPaths' => [__DIR__ . '/']]],
		]));
		self::assertNotSame($base, $this->salt([
			'paths' => [__DIR__],
			'orisai' => ['nette' => ['latte' => ['firstPartyPaths' => [__DIR__]], 'testPaths' => [__DIR__]]],
		]));
		self::assertNotSame($base, $this->salt([
			'paths' => [__DIR__, dirname(__DIR__)],
			'orisai' => ['nette' => ['latte' => ['firstPartyPaths' => [dirname(__DIR__)]], 'testPaths' => [__DIR__]]],
		]));
	}

	public function testASymbolMissingFromTheStubsCountsOnlyWhereTheConfiguredPathsMentionIt(): void
	{
		$dir = sys_get_temp_dir() . '/phpstan-config-salt-' . getmypid() . '-' . uniqid();
		FileSystem::write(
			$dir . '/src/Profiled.php',
			"<?php\nnamespace App;\nfinal class Profiled { public function stop(): void { spx_profiler_stop(); } }\n",
		);
		FileSystem::write($dir . '/src/Plain.php', "<?php\nnamespace App;\nfinal class Plain {}\n");

		try {
			$without = $this->salt([], [$dir . '/src'], []);

			self::assertSame(
				$without,
				$this->salt([], [$dir . '/src'], ['excimer_set_timeout']),
				'an unmentioned symbol',
			);
			self::assertNotSame(
				$without,
				$this->salt([], [$dir . '/src'], ['spx_profiler_stop']),
				'a mentioned function',
			);

			FileSystem::write(
				$dir . '/src/Plain.php',
				"<?php\nnamespace App;\nfinal class Plain extends \\Dom\\Unstubbed {}\n",
			);
			self::assertNotSame(
				$this->salt([], [$dir . '/src'], ['excimer_set_timeout']),
				$this->salt([], [$dir . '/src'], ['excimer_set_timeout', 'dom\\unstubbed']),
				'a mentioned namespaced class',
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testTheRunningPhpLacksStubsOnlyForFewSymbols(): void
	{
		$names = (new RuntimeOnlySymbols())->names();

		self::assertNotContains('strlen', $names);
		self::assertNotContains('arrayaccess', $names);
		self::assertNotContains('php_eol', $names);
		if (function_exists('spx_profiler_stop')) {
			self::assertContains('spx_profiler_stop', $names);
		}
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @param list<string> $paths
	 * @param list<string> $runtimeOnlySymbols
	 */
	private function salt(array $parameters, array $paths = [], array $runtimeOnlySymbols = []): string
	{
		$parameters['parametersNotInvalidatingCache'] = [['parameters', 'custom', 'editor'], ['parameters', 'top']];
		$container = $this->createStub(Container::class);
		$container->method('getParameters')->willReturn($parameters);
		$container->method('getParameter')->willReturnCallback(
			static fn (string $name): array => $name === 'paths' ? $paths : [],
		);
		$container->method('getServicesByTag')->willReturn([]);
		$container->method('getByType')->willReturnMap([
			[PhpVersion::class, self::getContainer()->getByType(PhpVersion::class)],
			// @phpstan-ignore phpstanApi.classConstant, phpstanApi.classConstant (the salt reads it)
			[ExtensionVersionProvider::class, self::getContainer()->getByType(ExtensionVersionProvider::class)],
		]);

		return (new PhpstanConfigSalt(
			$container,
			[],
			[],
			new TokenFactsStore(),
			new RuntimeOnlySymbols($runtimeOnlySymbols),
		))->get();
	}

}
