<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;

/**
 * The args of `{extends file, args}` (Latte 3.1.5) are checked against the parent's include contract.
 *
 * @group latte31
 */
final class ExtendsArgsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('extends-args');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testExtendsArgsSatisfyAndMismatchTheParentsDeclaredVars(): void
	{
		foreach (['page', 'child', 'child-bad', 'child-none'] as $name) {
			$this->project->write(
				"src/$name.latte",
				FileSystem::read(__DIR__ . "/Fixtures/extends-args/$name.latte"),
			);
		}

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier'] . ' '
				. $message['message'];
		}

		sort($findings);

		$missing = [
			"child-none.latte:1 orisai.nette.latte.includeMissingVariable Include target 'src/page.latte' requires variable \$n (int) that is not provided and has no default.",
			"child-none.latte:1 orisai.nette.latte.includeMissingVariable Include target 'src/page.latte' requires variable \$x (string) that is not provided and has no default.",
		];
		if (!InstalledVersionsGuard::satisfies('latte/latte', '>=3.1.5')) {
			$refused = "orisai.nette.latte.parseError Unexpected ',', expecting end of tag in {extends}";
			self::assertSame(["child-bad.latte:1 $refused", ...$missing, "child.latte:1 $refused"], $findings);

			return;
		}

		self::assertSame([
			"child-bad.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$n provided as string does not match declared type int in 'src/page.latte'.",
			"child-bad.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$x provided as int does not match declared type string in 'src/page.latte'.",
			...$missing,
			"child.latte:1 orisai.nette.latte.includeMissingVariable Include target 'src/page.latte' requires variable \$n (int) that is not provided and has no default.",
		], $findings);
	}

}
