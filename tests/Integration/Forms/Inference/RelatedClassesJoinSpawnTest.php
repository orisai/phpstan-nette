<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function strpos;

/**
 * A form a factory returns as a form on one path and as its subclass on another is the form, not the subclass, and an
 * `instanceof` narrows a traced local to a subclass.
 */
final class RelatedClassesJoinSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('related-classes-join');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/NamedForm.php', <<<'PHP'
<?php declare(strict_types = 1);

class NamedForm extends Nette\Application\UI\Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('name');
	}

	public function named(): void
	{
	}

}

PHP);
		$this->project->write('src/OtherForm.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherForm extends Nette\Application\UI\Form
{

}

PHP);
		$this->project->write('src/EitherControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EitherControl extends Nette\Application\UI\Control
{

	public bool $flag = false;

	public function make(): Nette\Application\UI\Form
	{
		if ($this->flag) {
			return new NamedForm();
		}

		return new Nette\Application\UI\Form();
	}

	public function read(): void
	{
		$form = $this->make();
		if ($form instanceof NamedForm) {
			$form->named();
		}

		$form->named();
	}

	public function unrelated(): void
	{
		$form = $this->flag ? new NamedForm() : new OtherForm();
		if ($form instanceof NamedForm) {
			$form->named();
		}
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheJoinIsTheWiderClass(): void
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'shipmonk.') === 0) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		self::assertSame(
			['EitherControl.php:24 Call to an undefined method Nette\Application\UI\Form::named().'],
			$findings,
		);
	}

}
