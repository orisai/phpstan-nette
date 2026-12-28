<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_diff;
use function array_fill_keys;
use function array_keys;
use function dirname;
use function explode;
use function preg_match;
use function sort;
use function str_repeat;
use function str_replace;
use function strpos;

/**
 * A helper filling the form it is given is typed while that form is traced: every read of the trace takes the types of
 * one pass over its body, however many reads there are.
 */
final class RepeatedScopePassSpawnTest extends BaseTestCase
{

	private const FIXTURE = 'HelpersReadingTheFormTheyFill.php';

	private const READ = "\t\t\$form->addSelect(\$name . '2', \$caption, \$this->optionsOf(\$form['filters']->getContainers()));\n";

	private const PREFILLED = "\t\t\t\$control = \$form[\$name];\n";

	private const TYPES = [
		'HelpersReadingTheFormTheyFill.php:17 Nette\Forms\Controls\TextInput',
		'PeerControl.php:29 Nette\Forms\Controls\TextInput',
		"PeerControl.php:30 'one'|'two'|null",
		"PeerControl.php:33 array{filters: array<int|string, array{name: string, kind: 'one'|'two'|null}>, ...<string, mixed>}",
	];

	private const PEER = <<<'PHP'
<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class PeerOfTheHelpers extends Control
{

	protected function createComponentPeer(): HelpersReadingTheFormTheyFill
	{
		return new HelpersReadingTheFormTheyFill();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count')->setRequired();
		$form->addText('copy')->setDefaultValue($this['peer']['form']['one']->getValue());

		return $form;
	}

	public function read(): void
	{
		$form = $this['peer']['form'];
		dumpType($form['filters'][0]['name']);
		dumpType($form['filters'][0]['kind']->getValue());
		dumpType($form['one']->getValue());
		dumpType($form['two3']->getValue());
		dumpType($form->getValues('array'));
		dumpType($form['three']);
		dumpType($this['form']['count']->getValue());
	}

}

PHP;

	public function testMoreReadsInAHelperTakeNoMorePasses(): void
	{
		$code = FileSystem::read(__DIR__ . '/Fixtures/' . self::FIXTURE);
		$more = str_replace(self::READ, str_repeat(self::READ, 6), $code, $replaced);
		self::assertSame(1, $replaced);

		$passes = self::passes($code);
		self::assertGreaterThan(0, $passes);
		self::assertSame($passes, self::passes($more));
	}

	/**
	 * A form asked beneath the form of a peer in one order and before it in the other: the same is reported and typed
	 * whichever class comes first, by one process and by workers, warm as cold.
	 */
	public function testTheOrderOfTheQuestionsDoesNotChangeWhatAPassTypes(): void
	{
		$code = str_replace(
			[self::PREFILLED, "\tprivate function prefill("],
			[
				self::PREFILLED . "\t\t\t\$control->setCaption((string) \$this['peer']['form']['count']->getValue());\n",
				"\tprotected function createComponentPeer(): PeerOfTheHelpers\n\t{\n\t\treturn new PeerOfTheHelpers();\n\t}\n\n"
				. "\tprivate function prefill(",
			],
			FileSystem::read(__DIR__ . '/Fixtures/' . self::FIXTURE),
			$replaced,
		);
		self::assertSame(2, $replaced);

		$reports = [];
		foreach (['Another', 'Peer'] as $peer) {
			foreach ([true, false] as $single) {
				$scenario = self::scenario();
				if ($single) {
					$scenario->singleProcess();
				}

				try {
					$scenario->write(
						$peer . 'Control.php',
						str_replace('PeerOfTheHelpers', $peer . 'Control', self::PEER),
					);
					$scenario->write(self::FIXTURE, str_replace('PeerOfTheHelpers', $peer . 'Control', $code));

					$label = $peer . ($single ? ', one process' : ', workers');
					$reports[$label] = self::findings($scenario->pristine()->getErrorText());
					$reports[$label . ', warm'] = self::findings($scenario->run()->getErrorText());
				} finally {
					$scenario->cleanup();
				}
			}
		}

		$first = $reports['Another, one process'];
		self::assertSame(array_fill_keys(array_keys($reports), $first), $reports);
		self::assertSame([], array_diff(self::TYPES, self::types($first)));
	}

	/**
	 * @param list<string> $findings
	 * @return list<string>
	 */
	private static function types(array $findings): array
	{
		$types = [];
		foreach ($findings as $finding) {
			$parts = explode(' :: phpstan.dumpType :: Dumped type: ', $finding);
			if (isset($parts[1])) {
				$types[] = $parts[0] . ' ' . $parts[1];
			}
		}

		return $types;
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $text): array
	{
		$lines = [];
		foreach (explode("\n", $text) as $line) {
			if (strpos($line, ComputationCountRule::PREFIX . '|') === false) {
				$lines[] = str_replace('AnotherControl', 'PeerControl', $line);
			}
		}

		sort($lines);

		return $lines;
	}

	private static function passes(string $code): int
	{
		$scenario = self::scenario();
		try {
			$text = $scenario->write(self::FIXTURE, $code)->singleProcess()->pristine()->getErrorText();
		} finally {
			$scenario->cleanup();
		}

		self::assertStringContainsString('Dumped type: Nette\Forms\Controls\TextInput', $text);

		return self::counted($text);
	}

	private static function counted(string $text): int
	{
		$counted = preg_match('~' . ComputationCountRule::PREFIX . '\|scope pass\|(\d+)~', $text, $match) === 1;
		self::assertTrue($counted, $text);

		return (int) $match[1];
	}

	private static function scenario(): InvalidationScenario
	{
		$root = dirname(__DIR__, 4);

		return InvalidationScenario::create(
			$root,
			'forms-scope-passes',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/computation-count.neon',
				$paths,
				$tmpDir,
				['bootstrapFiles' => [$root . '/tests/autoload.php']],
			)->getConfigPath(),
		);
	}

}
