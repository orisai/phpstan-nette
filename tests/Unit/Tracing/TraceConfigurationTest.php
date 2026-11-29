<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use InvalidArgumentException;
use OriPhpstan\Nette\Tracing\TraceConfiguration;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class TraceConfigurationTest extends BaseTestCase
{

	private const DEFAULTS = [
		'packageType' => null,
		'testPaths' => null,
		'traceModelledBodies' => false,
		'buildWorkers' => null,
	];

	public function testTheDefaultsAndValuesAreRead(): void
	{
		$defaults = new TraceConfiguration(self::DEFAULTS);
		self::assertNull($defaults->packageType());
		self::assertNull($defaults->testPaths());
		self::assertFalse($defaults->traceModelledBodies());
		self::assertNull($defaults->buildWorkers());

		$set = new TraceConfiguration([
			'packageType' => 'library',
			'testPaths' => ['tests'],
			'traceModelledBodies' => true,
			'buildWorkers' => 3,
		]);
		self::assertSame('library', $set->packageType());
		self::assertSame(['tests'], $set->testPaths());
		self::assertTrue($set->traceModelledBodies());
		self::assertSame(3, $set->buildWorkers());
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, string}>
	 */
	public static function provideInvalid(): iterable
	{
		yield 'an unknown key' => [
			['buildWorker' => 2] + self::DEFAULTS,
			"Unexpected item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}buildWorker'.",
		];

		yield 'a missing key' => [
			['traceModelledBodies' => false, 'buildWorkers' => null, 'packageType' => null],
			"The mandatory item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}testPaths' is missing.",
		];

		yield 'no workers' => [
			['buildWorkers' => 0] + self::DEFAULTS,
			"The item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}buildWorkers' expects to be int in range 1.. or null, 0 given.",
		];

		yield 'an unknown package type' => [
			['packageType' => 'app'] + self::DEFAULTS,
			"The item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}packageType' expects to be 'project'|'library'|null, 'app' given.",
		];

		yield 'a test path of a wrong type' => [
			['testPaths' => ['tests', 1]] + self::DEFAULTS,
			"The item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}testPaths\u{a0}›\u{a0}1' expects to be string, 1 given.",
		];

		yield 'a flag of a wrong type' => [
			['traceModelledBodies' => 'yes'] + self::DEFAULTS,
			"The item 'parameters\u{a0}›\u{a0}orisai\u{a0}›\u{a0}trace\u{a0}›\u{a0}traceModelledBodies' expects to be bool, 'yes' given.",
		];
	}

	/**
	 * @param array<string, mixed> $config
	 *
	 * @dataProvider provideInvalid
	 */
	public function testAnInvalidConfigurationIsRejected(array $config, string $message): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new TraceConfiguration($config);
	}

}
