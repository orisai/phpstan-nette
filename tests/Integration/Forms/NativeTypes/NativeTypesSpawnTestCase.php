<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\NativeTypes;

use Tests\OriPhpstan\Nette\Integration\Component\Tree\ReadTypesRule;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function explode;

/**
 * Asks PHPStan for the type and the native type of the expressions of a file, in both orders.
 */
abstract class NativeTypesSpawnTestCase extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('native-types');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @param array<string, string> $traced the type of each expression, which its native type must not hold
	 */
	protected function assertTracedTypeIsNotNative(string $code, array $traced): void
	{
		$this->project->write('src/Code.php', $code);
		$types = $this->types(true);
		self::assertSame($this->types(false), $types);
		foreach ($traced as $expression => $type) {
			self::assertArrayHasKey($expression, $types);
			foreach ($types[$expression] as [$found, $native]) {
				self::assertSame($type, $found, $expression);
				self::assertNotSame($type, $native, $expression);
				self::assertStringNotContainsString('{', $native, $expression);
			}
		}
	}

	/**
	 * @return array<string, list<array{string, string}>> the type and the native type by the expression
	 */
	private function types(bool $nativeFirst): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + ['projectType' => 'closed'],
			['src'],
			[
				'00.tests.readTypes' => [
					'class' => ReadTypesRule::class,
					'arguments' => [$nativeFirst],
					'tags' => ['phpstan.rules.rule'],
				],
			],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$types = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] !== ReadTypesRule::IDENTIFIER) {
				continue;
			}

			[$expression, $type, $native] = explode(' | ', $message['message'], 3) + ['', '', ''];
			$types[$expression][] = [$type, $native];
		}

		return $types;
	}

}
