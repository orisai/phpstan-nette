<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function explode;
use function sort;
use function substr;

/**
 * A tag whose target is a PHP constant reads the file the constant names.
 */
final class ConstantTargetSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('constant-target');
		$this->paths('layout.latte');
		$this->project->write('src/Panel.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Panel extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/panel.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/templates/layout.latte', "<b>{include content}</b>\n");
		$this->project->write('src/templates/part.latte', "{\$given}{\$missing}\n");
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAConstantNamesItsFile(): void
	{
		$this->panel(
			"{extends Paths::LAYOUT}\n{block content}{include Paths::DIR . '/part.latte', given => 1}{include nothing}{/block}\n",
		);

		self::assertSame(
			[
				"panel.latte:2 orisai.nette.latte.unknownBlock Block 'nothing' is not reachable from 'src/panel.latte'.",
				'part.latte:1 variable.undefined Undefined variable: $missing',
			],
			$this->analyse(),
		);
	}

	public function testAConstantNamingNoFileIsUnknownAndAnUnknownConstantDynamic(): void
	{
		$this->panel("{include Paths::GONE}\n{include (Paths::computed())}\n{include Paths::OF_THE_RUNTIME}\n");

		self::assertSame(
			[
				"panel.latte:1 orisai.nette.latte.unknownInclude Include target 'src/templates/gone.latte' does not exist.",
				'panel.latte:2 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'panel.latte:3 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
			],
			$this->analyse(),
		);
	}

	public function testWhatIsPassedToAConstantTargetIsCheckedAgainstItsDeclaration(): void
	{
		$this->project->write('src/templates/part.latte', "{varType int \$given}\n{\$given}\n");
		$this->panel(
			"{include Paths::PART, given => trim('a')}\n{include Paths::DIR . '/part.latte', given => trim('a')}\n",
		);

		self::assertSame(
			[
				"panel.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$given provided as string does not match declared type int in 'src/templates/part.latte'.",
				"panel.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$given provided as string does not match declared type int in 'src/templates/part.latte'.",
			],
			$this->analyse(),
		);
	}

	public function testAChangeOfTheConstantReachesTheTemplateOnAWarmRun(): void
	{
		$this->panel(
			"{extends Paths::LAYOUT}\n{block content}{include Paths::PART, given => 1, missing => 1}{/block}\n",
		);
		self::assertSame([], $this->analyse());

		$this->paths('gone.latte');
		self::assertSame(
			["panel.latte:1 orisai.nette.latte.unknownInclude Include target 'src/templates/gone.latte' does not exist."],
			$this->analyse(),
		);
	}

	private function panel(string $source): void
	{
		$this->project->write('src/panel.latte', $source);
	}

	private function paths(string $layout): void
	{
		$this->project->write('src/Paths.php', <<<PHP
<?php declare(strict_types = 1);

final class Paths
{

	public const DIR = __DIR__ . '/templates';

	public const LAYOUT = self::DIR . '/{$layout}';

	public const PART = 'templates/part.latte';

	public const GONE = self::DIR . '/gone.latte';

	public const OF_THE_RUNTIME = PHP_VERSION;

	public static function computed(): string
	{
		return 'part.latte';
	}

}

PHP);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'ignoreErrors' => [['identifier' => 'orisai.nette.latte.orphanTemplate', 'reportUnmatched' => false]],
				'projectType' => 'closed',
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$name = basename($message['file']);
			if (substr($name, -6) !== '.latte') {
				continue;
			}

			$findings[] = $name . ':' . $message['line'] . ' ' . $message['identifier'] . ' '
				. explode(' | ', $message['message'])[0];
		}

		sort($findings);

		return $findings;
	}

}
