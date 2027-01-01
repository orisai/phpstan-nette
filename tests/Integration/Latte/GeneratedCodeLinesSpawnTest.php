<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;

/**
 * A finding of PHPStan on the code rebuilt for a tag is on the line of the tag, and the rebuilt code gives none itself.
 */
final class GeneratedCodeLinesSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('generated-code-lines');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider provideTemplates
	 */
	public function testFindingsAreOnTheLineOfTheTag(string $template, array $expected): void
	{
		$this->project->write('src/Panel.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @property-read \Nette\Bridges\ApplicationLatte\DefaultTemplate $template */
final class Panel extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->name = 'name';
		$this->template->render(__DIR__ . '/panel.latte');
	}

	protected function createComponentChild(): Child
	{
		return new Child();
	}

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('field');

		return $form;
	}

}

final class Child extends \Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write('src/panel.latte', $template);

		self::assertSame($expected, $this->analyse());
	}

	/**
	 * @return Generator<string, array{string, list<string>}>
	 */
	public static function provideTemplates(): Generator
	{
		$dead = ' catch.neverThrown Dead catch - Throwable is never thrown in the try block.';

		yield 'a {try} around what throws nothing' => [
			"text\n\n{try}\n{\$name}\n\n{else}\n{\$gone}{/try}\n\n<p n:try>x</p>\n{try}\n{rollback}{/try}\n",
			['3' . $dead, '7 variable.undefined Undefined variable: $gone', '9' . $dead],
		];

		yield 'an {ifchanged}, whose body may be left out' => [
			"{foreach [1, 2] as \$i}\n\n{ifchanged \$name, \$gone}{var \$inside = \$i}{/ifchanged}\n{\$inside}\n{/foreach}\n",
			[
				'3 variable.undefined Undefined variable: $gone',
				'4 variable.undefined Variable $inside might not be defined.',
			],
		];

		yield 'the same tags outside and inside a block' => [
			"{control child}\n{form form}{input \$form['field']}{label \$form['field'] /}<input n:name=\"field\">{/form}\n"
				. "{block a}{control child}{form form}{input \$form['field']}{label \$form['field'] /}<input n:name=\"field\">"
				. "{/form}{/block}\n",
			[],
		];

		yield 'a variable of the author named as one of a tag' => [
			"{var \$_tmp = 'text'}{var \$_input = 1}\n{block a}{\$_tmp}{\$_input->x}{/block}\n",
			['2 property.nonObject Cannot access property $x on int.'],
		];
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (basename($message['file']) === 'panel.latte') {
				$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
			}
		}

		sort($findings);

		return $findings;
	}

}
