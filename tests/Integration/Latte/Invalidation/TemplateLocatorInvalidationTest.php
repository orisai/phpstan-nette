<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Latte\Locator\ScriptedTemplateLocator;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function implode;
use function is_file;

// A template a locator names created, deleted and renamed, and the locator itself edited: the facts read the
// located file's existence and the locator's source, so each edit re-analyses the calling class and the templates
// it reaches, and a cold run agrees with the warm one.
final class TemplateLocatorInvalidationTest extends LatteInvalidationMatrixCase
{

	private const UNUSED = 'Notifier.php:6 :: shipmonk.deadMethod :: Unused Notifier::welcome';

	private const TYPED = 'mail/welcome.latte:1 :: property.nonObject :: Cannot access property $x on string.';

	private string $scratchDir = '';

	public function testLocatedTemplateDeletedCreatedRenamedAndTheLocatorEdited(): void
	{
		$missing = static fn (InvalidationScenario $scenario): string => 'Notifier.php:8 :: orisai.nette.latte.templateMissing'
			. " :: Template file '" . $scenario->projectRelative(
				'mail/welcome.latte',
			) . "' does not exist. | Located by"
			. ' template locator ' . ScriptedTemplateLocator::class . ' for Vendorlike\\Mail\\MailManager::createMessage().';
		$this->assertScenario(
			'template-locator',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('mail/welcome.latte'),
					'expect' => static fn (InvalidationScenario $scenario): array => [self::UNUSED, $missing($scenario)],
					'reanalysed' => ['Notifier.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'mail/welcome.latte',
						"{\$name->x}\n",
					),
					'expect' => [self::UNUSED, self::TYPED],
					'reanalysed' => ['Notifier.php', 'mail/welcome.latte'],
				],
				[
					'mutate' => static function (InvalidationScenario $scenario): void {
						$scenario->delete('mail/welcome.latte');
						$scenario->write('mail/hello.latte', "{\$name->x}\n");
					},
					'expect' => static fn (InvalidationScenario $scenario): array => [
						self::UNUSED,
						$missing($scenario),
						'mail/hello.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path'
							. ' reaches this template file.',
						'mail/hello.latte:1 :: variable.undefined :: Undefined variable: $name',
					],
					'reanalysed' => ['Notifier.php', 'mail/hello.latte'],
				],
				[
					'mutate' => fn () => FileSystem::write(
						$this->scratchDir . '/locator-rule.php',
						self::locatorSource('hello'),
					),
					'expect' => [
						self::UNUSED,
						'mail/hello.latte:1 :: property.nonObject :: Cannot access property $x on string.',
					],
					'reanalysed' => ['Notifier.php', 'mail/hello.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedNotifier($scenario),
			[self::UNUSED, self::TYPED],
		);
	}

	public function testSingleProcessAndSpawnedWorkersAgree(): void
	{
		$single = $this->newScenario('template-locator-single')->singleProcess();
		$workers = $this->newScenario('template-locator-workers')->spawnWorkers();

		try {
			foreach ([$single, $workers] as $scenario) {
				$this->seed($scenario);
				self::seedNotifier($scenario);
			}

			$singleRun = $single->run();
			self::assertSame(
				self::UNUSED . "\n" . self::TYPED,
				$singleRun->getErrorText(),
				$singleRun->getDiagnostics(),
			);
			$cold = $workers->run();
			self::assertSame($singleRun->getErrorText(), $cold->getErrorText(), $cold->getDiagnostics());
			$warm = $workers->run();
			self::assertSame(0, $warm->getReanalysedFiles(), implode(', ', $warm->getAnalysedFiles()));
			self::assertSame($singleRun->getErrorText(), $warm->getErrorText());
		} finally {
			$single->cleanup();
			$workers->cleanup();
		}
	}

	private static function seedNotifier(InvalidationScenario $scenario): void
	{
			$scenario->write('Notifier.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Notifier
{

public function welcome(Vendorlike\Mail\MailManager $mails, string $name): string
{
	return $mails->createMessage('welcome', ['name' => $name]);
}

}

PHP);
			$scenario->write('mail/welcome.latte', "{\$name->x}\n");
	}

	protected function scratchParameters(string $scratchDir): array
	{
		FileSystem::write($scratchDir . '/vendorlike/MailManager.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike\Mail;

final class MailManager
{

	/**
	 * @param array<string, mixed> $params
	 */
	public function createMessage(string $name, array $params): string
	{
		return $name . count($params);
	}

}

PHP);

		$this->scratchDir = $scratchDir;
		if (!is_file($scratchDir . '/locator-rule.php')) {
			FileSystem::write($scratchDir . '/locator-rule.php', self::locatorSource(null));
		}

		return ['scanDirectories' => [$scratchDir . '/vendorlike']];
	}

	protected function scratchServices(): array
	{
		return [
			'scratchMailLocator' => [
				'class' => ScriptedTemplateLocator::class,
				'arguments' => [$this->scratchDir . '/locator-rule.php'],
				'tags' => ['orisai.nette.latte.templateLocator'],
			],
		];
	}

	private static function locatorSource(?string $rename): string
	{
		$name = $rename === null ? '$call->getStringArgument(0)' : "'$rename'";

		return <<<PHP
<?php declare(strict_types = 1);

return static fn (OriPhpstan\\Nette\\Latte\\Locator\\LocatorCall \$call): OriPhpstan\\Nette\\Latte\\Locator\\LocatedTemplates
	=> new OriPhpstan\\Nette\\Latte\\Locator\\LocatedTemplates(
		[dirname(\$call->getCallerFile()) . '/mail/' . $name . '.latte'],
		1,
		true,
	);

PHP;
	}

}
