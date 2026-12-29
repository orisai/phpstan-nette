<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Nette\Application\UI\Multiplier;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_values;
use function basename;
use function dirname;
use function preg_match;
use function sprintf;
use function strpos;

/**
 * A child read from a multiplier exists unless the factory may give null; what is read below it is judged by what the
 * factory gives.
 */
final class MultiplierRowReadsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('multiplier-row-reads');
		$this->project->write('src/Row.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

/** @orisai-nette-component-scope anyone any */ final class Row extends Control
{

	public function render(): void
	{
	}

	protected function createComponentDetail(): Row
	{
		return new Row();
	}

}

PHP);
		$this->project->write('src/Rows.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IComponent;

abstract class Rows extends Control
{

	/** @var callable(string): IComponent */
	private $factory;

	public function __construct(callable $factory, bool $some)
	{
		$this->factory = $factory;
		if ($some) {
			$this->addComponent(new Multiplier(static fn (): Row => new Row()), 'some');
			$this->addComponent(new Multiplier($factory), 'someUntraced');
		}
	}

	protected function createComponentRows(): Multiplier
	{
		return new Multiplier(static fn (): Row => new Row());
	}

	protected function createComponentBuilt(): Multiplier
	{
		return new Multiplier(static function (string $name): Row {
			$row = new Row();
			$row->addComponent(new Row(), 'added');

			return $row;
		});
	}

	protected function createComponentUntraced(): Multiplier
	{
		return new Multiplier($this->factory);
	}

	protected function createComponentCopied(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			$first = new Row();
			$row = $first;

			return $row;
		});
	}

	protected function createComponentNullable(): Multiplier
	{
		return new Multiplier(static fn (string $name): ?Row => $name === '5' ? null : new Row());
	}

	protected function createComponentForms(): Multiplier
	{
		return new Multiplier(static function (): Form {
			$form = new Form();
			$form->addText('title');

			return $form;
		});
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheReadsOfPhp(): void
	{
		$this->project->write('src/Reads.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Multiplier;

final class Reads extends Rows
{

	public function exist(string $name): void
	{
		$this['rows'][5];
		$this['rows']['5'];
		$this['rows']->getComponent('5');
		$this->getComponent('rows')->getComponent('5');
		$this->getComponent('rows-5');
		$this['rows-5'];
		$this['rows'][5]['detail'];
		$this['rows-5-detail'];
		$this['built'][5]['added'];
		$this['untraced'][5];
		$this['untraced'][5]['nope'];
		$this['rows'][$name];
		$this['rows'][$name]['nope'];
		$this['forms'][5]['title'];
		$rows = $this['rows'];
		$rows[5];
		$this['copied'][5];
		$this['copied'][5]['detail'];
		$this['copied-5-detail'];
		if (isset($this['untraced'][5])) {}
		if (isset($this['copied'][5]['detail'])) {}
		if (isset($this['copied-5']['detail'])) {}
		if ($this['untraced']->getComponent('5', false) === null) {}
		if ($this->getComponent('copied-5', false) === null) {}
	}

	public function missing(): void
	{
		$this['rows'][5]['nope'];
		$this['rows-5-nope'];
		$this['rows'][5]['detail']['nope'];
		$this['built'][5]['nope'];
		if (rand(0, 1) === 1) { $this['nullable'][5]; }
		$this['nullable'][5]['detail'];
		$this['some'][5];
		$this['rows']['no.pe'];
		$this['forms'][5]['nope'];
		$this['someUntraced'][5];
		$this['copied'][5]['nope'];
	}

	public function locals(): void
	{
		$rows = new Multiplier(static fn (): Row => new Row());
		$rows[5];
		$rows[5]['nope'];
		$nullable = new Multiplier(static fn (string $name): ?Row => $name === '5' ? null : new Row());
		$nullable[5];
	}

	public function given(Multiplier $rows): void
	{
		$rows[5];
		$rows['5'];
		if (isset($rows[5])) {}
		if ($rows->getComponent('5', false) === null) {}
	}

}

PHP);

		$type = (new ReflectionMethod(Multiplier::class, 'createComponent'))->getReturnType();
		// A factory giving null throws where createComponent() may not return it: each check creates the child.
		$constant = static fn (int $line): array => $type !== null && !$type->allowsNull()
			? [
				"Reads.php:$line orisai.nette.component.constantExistenceCheck Component '5' in isset() always exists on"
					. ' Nette\Application\UI\Multiplier.',
			]
			: [];

		self::assertSame(
			[
				'Reads.php:22 offsetAccess.nonOffsetAccessible Cannot access offset \'nope\' on'
					. ' Nette\ComponentModel\IComponent.',
				...$constant(29),
				self::finding('Reads.php', 38, "'nope' does not", 'Row'),
				self::finding('Reads.php', 39, "'rows-5-nope' does not", 'Reads'),
				self::finding('Reads.php', 40, "'nope' does not", 'Row'),
				self::finding('Reads.php', 41, "'nope' does not", 'Row'),
				self::finding('Reads.php', 42, "'5' may not", Multiplier::class),
				self::finding('Reads.php', 43, "'5' may not", Multiplier::class),
				self::finding('Reads.php', 44, "'some' may not", 'Reads'),
				'Reads.php:45 orisai.nette.component.shapeInvalidComponentName Component path \'no.pe\' has an invalid'
					. ' segment \'no.pe\'.',
				'Reads.php:46 orisai.nette.component.noSuchComponent Form component \'nope\' does not exist.',
				self::finding('Reads.php', 47, "'someUntraced' may not", 'Reads'),
				self::finding('Reads.php', 48, "'nope' does not", 'Row'),
				self::finding('Reads.php', 55, "'nope' does not", 'Row'),
				self::finding('Reads.php', 57, "'5' may not", Multiplier::class),
				...$constant(64),
			],
			$this->findings(),
		);
		self::assertSame(
			'The container may hold children the analysis does not name: the factory of the multiplier may return null.'
				. " Check isset(\$container['5']) before reading it.",
			$this->project->tipOf(
				$this->project->path('src/Reads.php'),
				42,
				"Component '5' may not exist on Nette\Application\UI\Multiplier.",
			),
		);
	}

	/**
	 * A field another method adds to the form, by a literal or a computed name of the child, may be there.
	 */
	public function testAFormOfAMultiplierAnotherMethodExtends(): void
	{
		foreach (['$id', "'5'"] as $child) {
			$this->project->write('src/Extended.php', <<<PHP
<?php declare(strict_types = 1);

final class Extended extends Rows
{

	public function handleExtend(string \$id): void
	{
		\$this['forms'][$child]->addText('extra');
	}

	public function read(): void
	{
		\$this['forms']['5']['title'];
		\$this['forms']['5']['extra'];
	}

}

PHP);

			self::assertSame(
				["Extended.php:14 orisai.nette.component.possiblyNoSuchComponent Form component 'extra' may not exist."],
				$this->findings(),
				$child,
			);
		}
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideAdds(): iterable
	{
		yield 'a literal name' => ["\$this['rows']['5']->addComponent(new Row(), 'extra');"];
		yield 'a computed name' => ["\$this['rows'][\$id]->addComponent(new Row(), 'extra');"];
		yield 'an offset of a computed name' => ["\$this['rows'][\$id]['extra'] = new Row();"];
		yield 'each child' => [
			"foreach (\$this['rows']->getComponents() as \$row) { \$row->addComponent(new Row(), 'extra'); }",
		];

		yield 'a local' => ["\$row = \$this['rows'][\$id]; \$row->addComponent(new Row(), 'extra');"];
		yield 'handed on' => ["\$this->fill(\$this['rows'][\$id]);"];
	}

	/**
	 * @dataProvider provideAdds
	 */
	public function testAChildAnotherMethodExtends(string $add): void
	{
		$this->project->write('src/Extended.php', <<<PHP
<?php declare(strict_types = 1);

final class Extended extends Rows
{

	public function handleExtend(string \$id): void
	{
		$add
	}

	public function read(): void
	{
		\$this['rows']['5']['extra'];
	}

	private function fill(Row \$row): void
	{
		\$row->addComponent(new Row(), 'extra');
	}

}

PHP);

		self::assertSame(
			[self::finding('Extended.php', 13, "'extra' may not", 'Row')],
			array_values(array_filter(
				$this->findings(),
				static fn (string $finding): bool => strpos($finding, ' orisai.') !== false,
			)),
		);
	}

	public function testTheReadsOfATemplate(): void
	{
		$this->project->write('src/widget.latte', <<<'LATTE'
{control rows-5}
{control "rows-5"}
{foreach [1, 2] as $id}{control "rows-$id"}{/foreach}
{var $a = $control['rows'][5]}
{var $a = $control['rows'][5]['detail']}
{control rows-5-detail}
{control untraced-5}
{var $a = $control['untraced'][5]['nope']}
{control rows-5-nope}
{var $a = $control['rows'][5]['nope']}
{if rand(0, 1) === 1}{control nullable-5}{/if}
{var $a = $control['nullable'][5]}
{control some-5}
{var $a = $control['rows']['no.pe']}
{var $a = $control['forms'][5]['title']}
{var $a = $control['forms'][5]['nope']}
{control copied-5-nope}
{control someUntraced-5}
{control copied-5-detail}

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
				self::finding('widget.latte', 9, "'rows-5-nope' does not", 'Widget'),
				self::finding('widget.latte', 10, "'nope' does not", 'Row'),
				self::finding('widget.latte', 11, "'nullable-5' may not", 'Widget'),
				self::finding('widget.latte', 12, "'5' may not", Multiplier::class),
				self::finding('widget.latte', 13, "'some-5' may not", 'Widget'),
				'widget.latte:16 orisai.nette.component.noSuchComponent Form component \'nope\' does not exist.',
				self::finding('widget.latte', 17, "'copied-5-nope' does not", 'Widget'),
				self::finding('widget.latte', 18, "'someUntraced-5' may not", 'Widget'),
			],
			$this->findings(),
		);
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
			if (preg_match(
				'~^(orisai\.nette\.(component|forms|latte)\.|offsetAccess|identical)~',
				(string) $message['identifier'],
			) === 1) {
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
			'%s:%d orisai.nette.component.%s Component %s exist on %s.',
			$file,
			$line,
			strpos($answer, 'may not') === false ? 'noSuchComponent' : 'possiblyNoSuchComponent',
			$answer,
			$owner,
		);
	}

}
