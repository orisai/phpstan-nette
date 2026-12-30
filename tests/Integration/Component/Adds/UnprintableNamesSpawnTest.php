<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sprintf;
use function str_replace;
use function strncmp;

/**
 * A name that is not valid UTF-8 is a name as any other: the run ends, with the findings a printable name has.
 */
final class UnprintableNamesSpawnTest extends BaseTestCase
{

	private const PANEL = <<<'PHP'
<?php declare(strict_types = 1);

final class Panel extends Nette\Application\UI\Control
{

	public function __construct(MenuNAME $menu)
	{
		$this->addComponent($menu, 'menu');
	}

}

final class Outside
{

	public function add(Panel $panel, MenuNAME $menu): void
	{
		$menu['late'] = $panel;
	}

	public function read(Panel $panel, MenuNAME $menu): void
	{
		$menu['menu'];
		$menu['late'];
	}

}

PHP;

	private const MENU = <<<'PHP'
<?php declare(strict_types = 1);

final class MenuNAME extends Nette\Application\UI\Control
{

}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('unprintable-names');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheFindingsAreThoseOfAPrintableName(): void
	{
		$printable = $this->analyse('Side');

		self::assertSame(
			[
				"Panel.php:23 orisai.nette.component.noSuchComponent Component 'menu' does not exist on MenuSide.",
				"Panel.php:24 orisai.nette.component.possiblyNoSuchComponent Component 'late' may not exist on MenuSide.",
			],
			$printable,
		);
		// PHPStan prints a name without the bytes it cannot send.
		self::assertSame(str_replace('MenuSide', 'Menu', $printable), $this->analyse("\xE9\xE8"));
	}

	/**
	 * @return list<string>
	 */
	private function analyse(string $name): array
	{
		$this->project->write('src/Panel.php', str_replace('NAME', $name, self::PANEL));
		$this->project->write('src/Menu.php', str_replace('NAME', $name, self::MENU));
		$this->project->write(
			'autoload.php',
			"<?php declare(strict_types = 1);\n\nrequire __DIR__ . '/src/Menu.php';\nrequire __DIR__ . '/src/Panel.php';\n",
		);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [__DIR__ . '/../../../autoload.php', $this->project->path('autoload.php')],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strncmp((string) $message['identifier'], 'orisai.', 7) !== 0) {
				continue;
			}

			$findings[] = sprintf(
				'%s:%d %s %s',
				basename($message['file']),
				$message['line'],
				$message['identifier'],
				$message['message'],
			);
		}

		return $findings;
	}

}
