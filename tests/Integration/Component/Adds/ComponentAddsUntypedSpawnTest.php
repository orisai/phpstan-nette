<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sprintf;
use function str_replace;
use function strpos;
use const PHP_VERSION_ID;

// An untyped parameter is a possible container only where its method shows component evidence, and a parameter
// declared `mixed` (by PHPDoc or natively) is data (rulings of 2026-11-25): attachImplicit() creates a component, so its
// add counts; attachSelf() hands `$this` only, which is no evidence; handleRemove() calls nothing of a component type.
final class ComponentAddsUntypedSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-untyped');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testUntypedParameters(): void
	{
		$native = PHP_VERSION_ID >= 80_000;
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$nativeRead = $native ? "\n\t\t\$this['native']->getName();" : '';
		$this->project->write('src/UntypedPresenter.php', <<<PHP
<?php declare(strict_types = 1);

final class UntypedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['implicit']->getName();
		\$this['self']->getName();
		\$this['documented']->getName();{$nativeRead}
	}

}

PHP);
		$nativeMethod = $native ? <<<'PHP'

	public function attachNative(mixed $parent): void
	{
		$parent['native'] = new Nette\Application\UI\Control();
	}

PHP : '';
		$this->project->write('src/Attacher.php', <<<PHP
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

final class Attacher extends Nette\Application\UI\Control
{

	private VendorSheet \$sheet;

	public function __construct(VendorSheet \$sheet)
	{
		\$this->sheet = \$sheet;
	}

	public function attachImplicit(\$parent): void
	{
		\$parent['implicit'] = new Nette\Application\UI\Control();
	}

	public function attachSelf(\$parent): void
	{
		\$parent['self'] = \$this;
	}

	/**
	 * @param mixed \$parent
	 */
	public function attachDocumented(\$parent): void
	{
		\$parent['documented'] = new Nette\Application\UI\Control();
	}
{$nativeMethod}
	public function handleRemove(\$id): void
	{
		\$this->sheet->setValue(\$id)->setValue('removed');
	}

}

PHP);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => ['nette' => ['packageType' => 'project']],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['message'] . ' | '
				. $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		$certain = static fn (int $line, string $name, string $factory): string => sprintf(
			"UntypedPresenter.php:%d Component '%s' does not exist on UntypedPresenter. | No path holds it here, and"
				. ' UntypedPresenter declares no createComponent%s().',
			$line,
			$name,
			$factory,
		);
		$expected = [
			"UntypedPresenter.php:8 Component 'implicit' may not exist on UntypedPresenter. | The container may hold"
				. ' children the analysis does not name: Attacher::attachImplicit() adds it. Check'
				. " isset(\$container['implicit']) before reading it.",
			$certain(9, 'self', 'Self'),
			$certain(10, 'documented', 'Documented'),
		];
		if ($native) {
			$expected[] = $certain(11, 'native', 'Native');
		}

		self::assertSame($expected, $findings);
	}

}
