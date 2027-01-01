<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Nette\Application\UI\Multiplier;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function sprintf;
use function strpos;

/**
 * An existence check of a multiplier's child is reported once, by this library, in PHP and in a template, and what is
 * checked below the child is constant only where the multiplier creates the child for certain.
 */
final class MultiplierRowChecksSpawnTest extends BaseTestCase
{

	private const ROW = 'Nette\Application\UI\Multiplier';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('multiplier-row-checks');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheChecksOfATemplate(): void
	{
		$this->writeRows();
		$this->project->write('src/widget.latte', <<<'LATTE'
{ifset $control['rows'][5]}a{/ifset}
{if isset($control['rows'][5])}a{/if}
<p n:ifset="$control['rows'][5]">a</p>
{if empty($control['rows'][5])}a{/if}
{var $row = $control['rows'][5] ?? null}
{ifset $control['some'][5]}a{/ifset}
{foreach [1, 2] as $i}{ifset $control['rows'][$i]}a{/ifset}{/foreach}
{ifset $control['rows']['no.pe']}a{/ifset}
{if $control['rows']->offsetExists('5')}a{/if}
{ifset $control['nullable'][5]}a{/ifset}

LATTE);
		$this->project->write('src/Widget.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Widget extends Rows
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

}

PHP);

		self::assertSame(
			[
				self::finding('widget.latte', 1, "'5' in isset() always", self::ROW),
				self::finding('widget.latte', 2, "'5' in isset() always", self::ROW),
				self::finding('widget.latte', 3, "'5' in isset() always", self::ROW),
				self::finding('widget.latte', 4, "'5' in empty() always", self::ROW),
				self::finding('widget.latte', 5, "'5' on left side of ?? always", self::ROW),
				self::finding('widget.latte', 9, "'5' in offsetExists() always", self::ROW),
				...(self::refusesNull() ? [self::finding('widget.latte', 10, "'5' in isset() always", self::ROW)] : []),
			],
			$this->findings(),
		);
	}

	public function testTheChecksOfPhp(): void
	{
		$this->writeRows();
		$this->project->write('src/Overriding.php', <<<'PHP'
<?php declare(strict_types = 1);

class Overridden extends Rows
{

	public function check(): void
	{
		if (isset($this['rows'][5])) {}
	}

}

final class Overriding extends Overridden
{

	protected function createComponentRows(): Nette\Application\UI\Multiplier
	{
		return new Nette\Application\UI\Multiplier(static fn (string $name): ?Row => $name === '5' ? null : new Row());
	}

}

PHP);
		$this->project->write('src/Checks.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Multiplier;

final class Checks
{

	public function rows(): void
	{
		$rows = new Multiplier(static fn (): Row => new Row());
		if (isset($rows[5])) {}
		if (isset($rows['5']['detail'])) {}
		if (isset($rows['5']['nope'])) {}
		$nullable = new Multiplier(static fn (string $name): ?Row => $name === '5' ? null : new Row());
		if (isset($nullable['5'])) {}
		if (isset($nullable['5']['detail'])) {}
		if (isset($nullable['5']['nope'])) {}
	}

}

PHP);

		$refusesNull = self::refusesNull();
		self::assertSame(
			[
				self::finding('Checks.php', 11, "'5' in isset() always", self::ROW),
				self::finding('Checks.php', 12, "'detail' in isset() always", 'Row'),
				self::finding('Checks.php', 13, "'nope' in isset() never", 'Row'),
				...($refusesNull ? [
					self::finding('Checks.php', 15, "'5' in isset() always", self::ROW),
					self::finding('Checks.php', 16, "'detail' in isset() always", 'Row'),
				] : []),
				self::finding('Checks.php', 17, "'nope' in isset() never", 'Row'),
				...($refusesNull ? [self::finding('Overriding.php', 8, "'5' in isset() always", self::ROW)] : []),
			],
			$this->findings(),
		);
	}

	public function testAContainerWhoseAnswerIsNotTheTreesIsSilent(): void
	{
		$this->writeRows();
		$this->project->write('src/Answering.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Answering extends Rows
{

	/**
	 * @param string $name
	 */
	public function offsetExists($name): bool
	{
		return $name === 'rows';
	}

	public function check(): void
	{
		if (isset($this['rows'][5])) {}
	}

}

PHP);
		$this->project->write('src/Constructing.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Constructing extends Rows
{

	public function __construct()
	{
		if (isset($this['rows'][5])) {}
	}

}

PHP);

		$this->project->write('src/Collected.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Collected
{

	/**
	 * @param ArrayAccess<string, Nette\Application\UI\Multiplier> $rows
	 */
	public function check(ArrayAccess $rows): void
	{
		if (isset($rows['rows'][5])) {}
	}

}

PHP);

		self::assertSame([], $this->findings());
	}

	public function testTheFieldsOfAFormTheMultiplierCreates(): void
	{
		$this->project->write('src/Forms.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;

final class Forms extends Control
{

	public function check(): void
	{
		if (isset($this['forms'][5]['title'])) {}
		if (isset($this['forms'][5]['box']['inner'])) {}
		if (isset($this['forms'][5]['nope'])) {}
		if (isset($this['nullable'][5]['title'])) {}
		if (isset($this['nullable'][5]['nope'])) {}
		$forms = $this['forms'];
		if (isset($forms['5']['title'])) {}
	}

	protected function createComponentForms(): Multiplier
	{
		return new Multiplier(fn (): Form => $this->createForm());
	}

	protected function createComponentNullable(): Multiplier
	{
		return new Multiplier(fn (string $name): ?Form => $name === '5' ? null : $this->createForm());
	}

	private function createForm(): Form
	{
		$form = new Form();
		$form->addText('title');
		$form->addContainer('box')->addText('inner');

		return $form;
	}

}

PHP);

		self::assertSame(
			[
				self::field(12, "'title' in isset() always"),
				self::field(13, "'inner' in isset() always"),
				self::field(14, "'nope' in isset() never"),
				...(self::refusesNull() ? [self::field(15, "'title' in isset() always")] : []),
				self::field(16, "'nope' in isset() never"),
			],
			$this->findings(),
		);
	}

	/**
	 * @requires PHP >= 8.0
	 */
	public function testAUnionTheFactoryDeclaresTellsWhetherItGivesNull(): void
	{
		$this->writeRows();
		$this->project->write('src/Unions.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Multiplier;

final class Unions extends Rows
{

	public function check(): void
	{
		if (isset($this['either'][5])) {}
		if (isset($this['orNull'][5])) {}
	}

	protected function createComponentEither(): Multiplier
	{
		return new Multiplier(static fn (string $name): Row|Unions => $name === '5' ? new Row() : new Unions(true));
	}

	protected function createComponentOrNull(): Multiplier
	{
		return new Multiplier(static fn (string $name): Row|null => $name === '5' ? null : new Row());
	}

}

PHP);

		self::assertSame(
			[
				self::finding('Unions.php', 10, "'5' in isset() always", self::ROW),
				...(self::refusesNull() ? [self::finding('Unions.php', 11, "'5' in isset() always", self::ROW)] : []),
			],
			$this->findings(),
		);
	}

	private function writeRows(): void
	{
		$this->project->write('src/Row.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class Row extends Control
{

	protected function createComponentDetail(): Row
	{
		return new Row();
	}

}

PHP);
		$this->project->write('src/Rows.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Multiplier;

abstract class Rows extends Control
{

	public function __construct(bool $some)
	{
		if ($some) {
			$this->addComponent(new Multiplier(static fn (): Row => new Row()), 'some');
		}
	}

	protected function createComponentRows(): Multiplier
	{
		return new Multiplier(static fn (): Row => new Row());
	}

	protected function createComponentNullable(): Multiplier
	{
		return new Multiplier(static fn (string $name): ?Row => $name === '5' ? null : new Row());
	}

}

PHP);
	}

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (
				$message['identifier'] === 'orisai.nette.component.constantExistenceCheck'
				|| strpos((string) $message['identifier'], '.offset') !== false
			) {
				$findings[] = sprintf(
					'%s:%d %s %s',
					basename($message['file']),
					$message['line'],
					$message['identifier'],
					$message['message'],
				);
			}
		}

		return $findings;
	}

	private static function finding(string $file, int $line, string $answer, string $owner): string
	{
		return sprintf(
			'%s:%d orisai.nette.component.constantExistenceCheck Component %s exists on %s.',
			$file,
			$line,
			$answer,
			$owner,
		);
	}

	private static function field(int $line, string $answer): string
	{
		return sprintf(
			'Forms.php:%d orisai.nette.component.constantExistenceCheck Form component %s exists.',
			$line,
			$answer,
		);
	}

	private static function refusesNull(): bool
	{
		$type = (new ReflectionMethod(Multiplier::class, 'createComponent'))->getReturnType();

		return $type !== null && !$type->allowsNull();
	}

}
