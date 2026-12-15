<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function strpos;

/**
 * A read of the form an interface's method returns, where a scanned class implements it, is open in both project types.
 */
final class InterfaceFactoryReadSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('interface-factory-read');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/OutsideFactory.php', <<<'PHP'
<?php declare(strict_types = 1);

interface OutsideFactory
{

	public function create(): Nette\Application\UI\Form;

}

PHP);
		$this->project->write('src/NamedOutsideFactory.php', <<<'PHP'
<?php declare(strict_types = 1);

final class NamedOutsideFactory implements OutsideFactory
{

	public function create(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('x');

		return $form;
	}

}

PHP);
		$this->project->write('src/OutsideReader.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OutsideReader
{

	private OutsideFactory $outside;

	public function __construct(OutsideFactory $outside)
	{
		$this->outside = $outside;
	}

	public function read(): void
	{
		$o = $this->outside->create();
		$o['x']->getName();
		$this->outside->create()['x']->getName();
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheReadsAreOpenInBothProjectTypes(): void
	{
		$expected = [
			"OutsideReader.php:16 Form component 'x' may not exist. | The form shape is open. Form shape opened by:"
				. ' unresolved_origin. Check it with isset() or getComponent($name, false) first.',
		];

		self::assertSame($expected, $this->findings('closed'));
		self::assertSame($expected, $this->findings('open'));
	}

	/**
	 * @return list<string>
	 */
	private function findings(string $type): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => $type,
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.') !== 0) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'] . ' | '
				. $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		return $findings;
	}

}
