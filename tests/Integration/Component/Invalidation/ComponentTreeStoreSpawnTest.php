<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_keys;
use function dirname;
use function explode;
use function is_file;
use function sort;

// The component tree's answers are kept across runs: a run with the stores kept traces no tree, an edit of a file an
// answer read (a factory's body, a parent class, the class itself) or a new class an answer found absent traces again
// only the answers that depend on it, and every
// run reports what a run with every store deleted reports.
final class ComponentTreeStoreSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FIRST = [
		'Nette\\Application\\UI\\Control y',
		'StoreBox made',
		'StoreHost base',
		'StoreHost base-inBase',
		'StoreHost made',
		'StoreHost made-later',
		'StoreHost made-made',
		'StoreHost made-missing',
		'StoreOther ghost',
		'StoreOther ghost-y',
		'StoreOther plain',
		'StoreOther plain-x',
	];

	private const MADE = ['StoreHost made', 'StoreHost made-later', 'StoreHost made-made', 'StoreHost made-missing'];

	private const BASE = ['StoreHost base', 'StoreHost base-inBase'];

	public function testAnEditTracesAgainOnlyTheAnswersThatReadTheFile(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-tree-store',
			static function (array $paths, string $tmpDir): string {
				$config = IsolatedPhpstanConfig::create(self::CONFIG, $paths, $tmpDir)->getConfigPath();
				$wrapper = $tmpDir . '/tree-trace-log-wrapper.neon';
				FileSystem::write(
					$wrapper,
					"includes:\n\t- " . $config . "\n\t- " . __DIR__ . "/tree-trace-log.neon\n",
				);

				return $wrapper;
			},
		);

		try {
			$scenario->write('StoreLeaves.php', self::leaves());
			$scenario->write('StoreBase.php', self::base(''));
			$scenario->write('StoreMaker.php', self::maker(''));
			$scenario->write('StoreHost.php', self::host(''));
			$scenario->write('StoreOther.php', self::other());
			$settled = $scenario->settle();
			self::assertNotSame('(no errors)', $settled->getErrorText());
			self::assertSame(self::FIRST, self::traced($scenario));

			$scenario->cold();
			self::assertSame([], self::traced($scenario));

			$scenario->write('StoreMaker.php', self::maker("\t\t\$box['missing'] = new StoreLeaf();\n"));
			// A read of the child the edit added asks a question no run asked before.
			self::assertEditTraces($scenario, ['StoreBox missing', ...self::MADE]);

			$scenario->write('StoreBase.php', self::base("\t\t\$box['inBase'] = new StoreLeaf();\n"));
			self::assertEditTraces($scenario, ['StoreBox inBase', ...self::BASE, ...self::MADE]);

			$scenario->write(
				'StoreHost.php',
				self::host(
					"\tpublic function handleAdd(): void\n\t{\n\t\t\$this['made']['later'] = new StoreLeaf();\n\t}\n\n",
				),
			);
			self::assertEditTraces($scenario, [...self::BASE, ...self::MADE]);

			$scenario->write('StoreGhost.php', self::ghost());
			self::assertEditTraces($scenario, [
				'StoreGhost y',
				'StoreOther ghost',
				'StoreOther ghost-y',
				'StoreOther plain',
				'StoreOther plain-x',
			]);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @param list<string> $expected
	 */
	private static function assertEditTraces(InvalidationScenario $scenario, array $expected): void
	{
		$warm = $scenario->settle();
		self::assertSame($expected, self::traced($scenario), $warm->getErrorText());
		self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		self::assertSame([], self::traced($scenario));
		self::assertSame($warm->getErrorText(), $scenario->pristine()->getErrorText());
		self::traced($scenario);
	}

	/**
	 * @return list<string>
	 */
	private static function traced(InvalidationScenario $scenario): array
	{
		$log = $scenario->getTmpDir() . '/' . TreeTraceLogRule::LOG;
		if (!is_file($log)) {
			return [];
		}

		$keys = [];
		foreach (explode("\n", FileSystem::read($log)) as $line) {
			if ($line !== '') {
				$keys[$line] = true;
			}
		}

		FileSystem::delete($log);
		$keys = array_keys($keys);
		sort($keys);

		return $keys;
	}

	private static function leaves(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class StoreLeaf extends Control
{

}

final class StoreBox extends Control
{

}

PHP;
	}

	private static function base(string $add): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

abstract class StoreBase extends Control
{

	protected function createComponentBase(): StoreBox
	{
		\$box = new StoreBox();
$add
		return \$box;
	}

}

PHP;
	}

	private static function maker(string $add): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class StoreMaker
{

	public function create(): StoreBox
	{
		\$box = new StoreBox();
		\$box['made'] = new StoreLeaf();
$add
		return \$box;
	}

}

PHP;
	}

	private static function host(string $signal): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class StoreHost extends StoreBase
{

	private StoreMaker \$maker;

	public function __construct(StoreMaker \$maker)
	{
		\$this->maker = \$maker;
	}

$signal	public function render(): void
	{
		\$this['made']['made']->getName();
		\$this['made']['missing']->getName();
		\$this['made']['later']->getName();
		\$this['base']['inBase']->getName();
	}

	protected function createComponentMade(): StoreBox
	{
		return \$this->maker->create();
	}

}

PHP;
	}

	private static function ghost(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class StoreGhost extends Control
{

	public function __construct()
	{
		$this['y'] = new StoreLeaf();
	}

}

PHP;
	}

	private static function other(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class StoreOther extends Control
{

	public function render(): void
	{
		$this['plain']['x']->getName();
		$this['ghost']['y']->getName();
	}

	protected function createComponentGhost(): Control
	{
		return new StoreGhost();
	}

	protected function createComponentPlain(): StoreBox
	{
		return new StoreBox();
	}

}

PHP;
	}

}
