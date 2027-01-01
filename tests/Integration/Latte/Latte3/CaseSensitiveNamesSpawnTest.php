<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Composer\InstalledVersions;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function realpath;
use const PHP_VERSION_ID;

/**
 * Latte 3 reports a filter or function name differing from the registered one only in case as unknown; Latte 3.0 still
 * resolves such a function.
 *
 * @group latte3
 */
final class CaseSensitiveNamesSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('case-sensitive-names');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testMisCasedFiltersAndFunctionsAreReported(): void
	{
		$this->project->write('src/names.latte', FileSystem::read(__DIR__ . '/Fixtures/case-sensitive/names.latte'));

		$filter = static fn (string $written, string $registered): string => "orisai.nette.latte.filterCaseMismatch Latte filter '$written' differs in case from the registered '$registered'. | Latte 3 resolves filter names case-sensitively.";
		$function = InstalledVersionsGuard::latteLine() === '3.0'
			? static fn (string $written, string $registered): string => "orisai.nette.latte.functionCaseMismatch Latte function '$written' differs in case from the registered '$registered'. | Latte 3.0 resolves it with a warning, Latte 3.1 does not resolve it."
			: static fn (string $written, string $registered): string => "orisai.nette.latte.functionCaseMismatch Latte function '$written' differs in case from the registered '$registered'. | Latte 3 resolves function names case-sensitively.";

		self::assertSame(
			[
				'2 ' . $filter('firstupper', 'firstUpper'),
				'4 ' . $filter('shoutED', 'shouted'),
				'6 ' . $function('LengthOf', 'lengthOf'),
				...InstalledVersionsGuard::latteLine() === '3.0'
					? ['6 argument.type Parameter #1 $string of function strlen expects string, array given.']
					: [],
				'8 ' . $function('Repeated', 'repeated'),
				"10 orisai.nette.latte.unknownFilter Unknown Latte filter 'nope'.",
			],
			$this->analyse(),
		);
	}

	/** A mis-cased first-class callable is the template's parse error before Latte 3.0.29, never an internal error. */
	public function testMisCasedFirstClassCallableIsNoInternalError(): void
	{
		$this->project->write('src/callable.latte', "{var \$f = LengthOf(...)}\n");

		$latteDir = InstalledVersions::getInstallPath('latte/latte');
		self::assertNotNull($latteDir);

		$errors = $this->analyse();
		if (InstalledVersionsGuard::satisfies('latte/latte', '<3.0.29')) {
			self::assertSame(
				[
					"1 orisai.nette.latte.parseError Thrown exception 'Latte\\Compiler\\Nodes\\Php\\Expression\\AuxiliaryNode::__construct(): "
					. 'Argument #2 ($nodes) must be of type array, null given, called in '
					. realpath($latteDir) . '/src/Latte/Essential/Passes.php\'',
				],
				$errors,
			);

			return;
		}

		$tip = InstalledVersionsGuard::latteLine() === '3.0'
			? 'Latte 3.0 resolves it with a warning, Latte 3.1 does not resolve it.'
			: 'Latte 3 resolves function names case-sensitively.';
		self::assertSame(
			[
				"1 orisai.nette.latte.functionCaseMismatch Latte function 'LengthOf' differs in case from the registered 'lengthOf'. | $tip",
			],
			$errors,
		);
	}

	/** Before Latte 3.1.13 the 3.1 line compiles a callable of a function on PHP 8.6 only. */
	public function testACallableOfAFunctionIsTypedAsTheFunction(): void
	{
		$this->project->write('src/callable.latte', "{var \$f = lengthOf(...)}\n{\$f([])}\n");

		$errors = $this->analyse();
		if (InstalledVersionsGuard::satisfies('latte/latte', '>=3.1 <3.1.13') && PHP_VERSION_ID < 80600) {
			self::assertCount(1, $errors);
			self::assertStringStartsWith('1 orisai.nette.latte.parseError ', $errors[0]);

			return;
		}

		self::assertSame(['2 argument.type Parameter #1 $string of closure expects string, array given.'], $errors);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				// Without it the scope reads require.php of this library's composer.json (7.4), where the
				// first-class callable the template compiles to is callable.notSupported.
				'phpVersion' => PHP_VERSION_ID,
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'engineLoader' => __DIR__ . '/Fixtures/case-sensitive/engine-loader.php',
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		return $findings;
	}

}
