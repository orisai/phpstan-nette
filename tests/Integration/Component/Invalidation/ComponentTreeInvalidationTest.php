<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// The class of a child is read from the bodies its factory calls in other files: an edit of such a body re-analyses
// the reader and changes its type, a comment does not, and the warm run reports what a cold run reports.
final class ComponentTreeInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FINDING = 'TreeReader.php:8 :: method.notFound :: '
		. 'Call to an undefined method TreeSecondLeaf::first().';

	public function testAnEditOfTheFactoryInAnotherFileChangesTheReadersType(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-tree-factory',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('TreeLeaves.php', self::leaves());
			$scenario->write('TreeHost.php', self::host());
			$scenario->write('TreeMaker.php', self::maker('', 'TreeFirstLeaf'));
			$scenario->write('TreeReader.php', self::reader());
			self::assertSame('(no errors)', $scenario->settle()->getErrorText());

			$scenario->write('TreeMaker.php', self::maker('', 'TreeSecondLeaf'));
			$first = $scenario->run();
			self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
			self::assertSame(['TreeMaker.php', 'TreeReader.php'], $first->getAnalysedFiles());
			$warm = $scenario->settle();
			self::assertSame(self::FINDING, $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('TreeMaker.php', self::maker("\t\t// The second leaf.\n", 'TreeSecondLeaf'));
			$first = $scenario->run();
			self::assertSame(['TreeMaker.php'], $first->getAnalysedFiles());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('TreeMaker.php', self::maker('', 'TreeFirstLeaf'));
			$first = $scenario->run();
			self::assertSame(['TreeMaker.php', 'TreeReader.php'], $first->getAnalysedFiles());
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function leaves(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class TreeFirstLeaf extends Control
{

	public function first(): void
	{
	}

}

final class TreeSecondLeaf extends Control
{

}

PHP;
	}

	private static function host(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class TreeHost extends Control
{

	protected function createComponentLeaf(): Control
	{
		return (new TreeMaker())->make();
	}

}

PHP;
	}

	private static function maker(string $comment, string $leaf): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class TreeMaker
{

	public function make(): Control
	{
$comment		return new $leaf();
	}

}

PHP;
	}

	private static function reader(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class TreeReader
{

	public function read(TreeHost $host): void
	{
		$host['leaf']->first();
	}

}

PHP;
	}

}
