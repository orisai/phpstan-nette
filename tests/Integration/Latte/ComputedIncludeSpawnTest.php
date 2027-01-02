<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function explode;
use function lcfirst;
use function sort;
use function strncmp;
use function substr;

/**
 * A template a tag computing its target may include is no orphan, and is judged with the renderers of the including
 * template as possible ones.
 */
final class ComputedIncludeSpawnTest extends BaseTestCase
{

	private const TIP = 'The template is included by a tag whose target is not a constant.';

	private const ORPHAN = 'latte.orphanTemplate No analysable render, include or layout path reaches this template file.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('computed-include');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @param array<string, string> $templates
	 * @param list<string> $expected
	 *
	 * @dataProvider provideTemplates
	 */
	public function testAPartialAComputedTargetMayName(array $templates, array $expected): void
	{
		$this->control('Panel');
		$this->templates($templates);

		self::assertSame($expected, $this->analyse());
	}

	/**
	 * @return Generator<string, array{array<string, string>, list<string>}>
	 */
	public static function provideTemplates(): Generator
	{
		$loop = "{foreach ['text', 'other'] as \$t}{include \"_field.\$t.latte\"}{/foreach}";

		yield 'the form, the control and the variables of the including template' => [
			[
				'panel' => "{form edit}$loop{/form}",
				'_field.text' => "{input name}{input gone}\n{link save!}{link gone!}\n{control gone}{control edit}\n{\$missing}",
				'_field.other' => 'text',
			],
			[
				'_field.text:1 ' . self::possibly('gone', self::TIP),
				'_field.text:2 link.possiblySignalNotFound Link destination \'gone!\' names signal \'gone\', but Panel has no'
					. ' public method handleGone(). | ' . self::TIP,
				'_field.text:3 component.possiblyNoSuchComponent Component \'gone\' may not exist on'
					. ' Nette\Application\UI\Control. | ' . self::TIP . ' Check {ifset $control[\'gone\']} before reading it.',
				'_field.text:4 variable.undefined Variable $missing might not be defined. | The {include} in'
					. ' \'src/panel.latte\' computes its target, which may be another template, so the variables of'
					. ' this template are not known completely.',
			],
		];

		yield 'a name none of the strings gives' => [
			['panel' => $loop, '_field.date' => 'text', '_field.text' => 'text', '_field.other' => 'text'],
			['_field.date:1 ' . self::ORPHAN],
		];

		yield 'any value of an unknown variable' => [
			['panel' => '{include "_field.{$control->getName()}.latte"}', '_field.date' => 'text', '_row' => 'text'],
			['_row:1 ' . self::ORPHAN],
		];

		yield 'a target of no text' => [
			['panel' => '{include $control->getUniqueId()}', '_row' => 'text'],
			['_row:1 ' . self::ORPHAN],
		];

		yield 'an include of the partial' => [
			['panel' => "{form edit}$loop{/form}", '_field.text' => "{include '_deep.latte'}", '_deep' => '{input gone}', '_field.other' => 'text'],
			['_deep:1 ' . self::possibly('gone', self::TIP)],
		];

		yield 'a form the partial opens' => [
			['panel' => $loop, '_field.text' => '{form edit}{input gone}{/form}', '_field.other' => 'text'],
			['_field.text:1 ' . self::possibly('gone', self::TIP)],
		];

		yield 'a constant include of the partial too, which decides' => [
			['panel' => "{form edit}{include '_field.text.latte'}{/form}$loop", '_field.text' => '{input gone}', '_field.other' => 'text'],
			["_field.text:1 component.noSuchComponent Control 'gone' does not exist on form 'edit' (Panel)."],
		];

		$lost = self::ORPHAN . ' | Included only from templates that are themselves unreachable: src/lost.latte.';

		yield 'an orphan computing the target' => [
			['panel' => 'text', 'lost' => $loop, '_field.text' => 'text', '_field.other' => 'text'],
			[
				"_field.other:1 $lost",
				"_field.text:1 $lost",
				'lost:1 ' . self::ORPHAN,
			],
		];

		yield 'a layout' => [
			['panel' => "{layout \"@{\$control->getName()}.latte\"}\n{block content}text{/block}", '@simple' => '{include content}'],
			['panel:1 latte.dynamicExtends Include target cannot be determined statically.'],
		];
	}

	public function testTheStringsATemplateClassDeclares(): void
	{
		$this->control('Panel');
		$this->project->write('src/PanelTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PanelTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	/** @var 'text'|'other' */
	public string $type;

}

PHP);
		$this->templates([
			'panel' => "{templateType PanelTemplate}\n{include \"_field.\$type.latte\"}",
			'_field.date' => 'text',
			'_field.text' => 'text',
		]);

		$findings = $this->analyse();
		self::assertContains('_field.date:1 ' . self::ORPHAN, $findings);
		self::assertNotContains('_field.text:1 ' . self::ORPHAN, $findings);
	}

	public function testAChangeOfTheRendererOrOfTheTargetReachesThePartialOnAWarmRun(): void
	{
		$this->control('Panel');
		$this->templates([
			'panel' => '{include "_field.{$control->getName()}.latte"}',
			'_field.text' => '{link gone!}',
		]);
		self::assertCount(1, $this->analyse());

		$this->control('Panel', "\n\tpublic function handleGone(): void\n\t{\n\t}\n");
		self::assertSame([], $this->analyse());

		$this->templates(['panel' => 'text']);
		self::assertContains('_field.text:1 ' . self::ORPHAN, $this->analyse());
	}

	private static function possibly(string $control, string $tip): string
	{
		return "component.possiblyNoSuchComponent Control '$control' may not exist on form 'edit' (Panel). | $tip";
	}

	/**
	 * @param array<string, string> $templates name without the extension => source
	 */
	private function templates(array $templates): void
	{
		foreach ($templates as $name => $source) {
			$this->project->write("src/$name.latte", $source . "\n");
		}
	}

	private function control(string $class, string $members = ''): void
	{
		$file = lcfirst($class) . '.latte';
		$this->project->write("src/$class.php", <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\\Application\\UI\\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\\Bridges\\ApplicationLatte\\DefaultTemplate::class;
	}

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/$file');
		\$template->render();
	}

	protected function createComponentEdit(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addText('name');

		return \$form;
	}

	public function handleSave(): void
	{
	}
$members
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
				'ignoreErrors' => [
					['identifier' => 'return.unusedType', 'reportUnmatched' => false],
					['identifier' => 'echo.nonString', 'reportUnmatched' => false],
					['identifier' => 'orisai.nette.latte.dynamicInclude', 'reportUnmatched' => false],
				],
				'projectType' => 'closed',
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
			$reason = $tip === null ? '' : explode("\nGenerated by", $tip)[0];
			$findings[] = basename($message['file'], '.latte') . ':' . $message['line'] . ' '
				. (strncmp($identifier, 'orisai.nette.', 13) === 0 ? substr($identifier, 13) : $identifier) . ' '
				. explode(' | ', $message['message'])[0]
				. ($reason === '' || strncmp($reason, 'Generated by', 12) === 0 ? '' : ' | ' . $reason);
		}

		sort($findings);

		return $findings;
	}

}
