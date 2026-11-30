<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\RecursiveTypes;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function class_exists;
use function dirname;
use function explode;
use function implode;
use function strpos;

// Types of a class's own recursive aliases reaching a template (PHPStan's recursive types, phpstan-src#7257): a type a
// template variable gets from PHP must read back in the template's global namespace as a supertype of the value's
// type, or it is mixed (ScopeValueTyper::describe()). Today such an alias is circular (an error type, so mixed); with
// recursive types its name would reach the template, where `Item` reads as the class Item and `Node` as a class
// nobody declares. Either way the template reads the tree two levels deep without a finding.
final class RecursiveTypesSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../TemplateProperties/template-properties.neon';

	private const HEAD = "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\n\n";

	public function testARecursiveAliasOfTheRendererReadsBackOrIsMixed(): void
	{
		$scenario = self::scenario('recursive-alias', []);
		try {
			$scenario->write('Item.php', "<?php declare(strict_types = 1);\n\nfinal class Item\n{\n\n}\n");
			$scenario->write('TreeControl.php', self::HEAD . <<<'PHP'
/**
 * @phpstan-type Item array{title: string, children: list<Item>}
 * @phpstan-type Node array{title: string, children: list<Node>}
 * @phpstan-type Flat array{title: string, children: list<mixed>}
 */
final class TreeControl extends Control
{

	public function render(): void
	{
		$this->template->items = $this->items();
		$this->template->nodes = $this->nodes();
		$this->template->flat = $this->flat();
		$this->template->render(__DIR__ . '/tree.latte');
	}

	/**
	 * @return list<Item>
	 */
	private function items(): array
	{
		return [];
	}

	/**
	 * @return list<Node>
	 */
	private function nodes(): array
	{
		return [];
	}

	/**
	 * @return list<Flat>
	 */
	private function flat(): array
	{
		return [];
	}

}

PHP);
			$scenario->write(
				'tree.latte',
				"{foreach \$items as \$item}{foreach \$item['children'] as \$child}{\$child['title']}"
				. "{foreach \$child['children'] as \$grand}{\$grand['title']}{/foreach}{/foreach}{/foreach}\n"
				. "{foreach \$nodes as \$node}{foreach \$node['children'] as \$child}{\$child['title']}"
				. "{foreach \$child['children'] as \$grand}{\$grand['title']}{/foreach}{/foreach}{/foreach}\n"
				. "{foreach \$flat as \$item}{\$item['title']|upper}{foreach \$item['children'] as \$child}"
				. "{\$child|noescape}{/foreach}{/foreach}\n",
			);

			$run = $scenario->settle();
			self::assertSame('', self::templateFindings($run), $run->getErrorText());
			self::assertSame(self::templateFindings($run), self::templateFindings($scenario->cold()));
		} finally {
			$scenario->cleanup();
		}
	}

	// The entry points a recursive alias can pass through: a form's default values, a template variable declared by
	// {varType}, a form tag type read by TypeStringResolver. Runs once PHPStan ships recursive types; what it asserts
	// is that the analysis ends, prints no recursion marker and answers the same warm and cold.
	public function testARecursiveAliasThroughEveryEntryPointEnds(): void
	{
		if (!class_exists('PHPStan\Type\RecursiveType')) {
			self::markTestSkipped('The installed PHPStan has no recursive types.');
		}

		$scenario = self::scenario('recursive-smoke', ['Tree' => 'array{title: string, children: list<Tree>}']);
		try {
			$scenario->write('TreeFormControl.php', self::HEAD . <<<'PHP'
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

/**
 * @form-read-type Tree
 */
final class TreeInput extends Nette\Forms\Controls\BaseControl
{

}

final class TreeFormControl extends Control
{

	/**
	 * @param Tree $tree
	 */
	public function fill(array $tree): void
	{
		$form = $this->getComponent('form');
		$form->setDefaults(['tree' => $tree, 'title' => $tree['title']]);
		$form['title']->setDefaultValue($tree['title']);
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('title');
		$form->addComponent(new TreeInput(), 'tree');

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/tree-form.latte');
	}

}

PHP);
			$scenario->write(
				'tree-form.latte',
				"{varType Tree \$tree}\n{foreach \$tree['children'] as \$child}{\$child['title']}{/foreach}\n",
			);

			$run = $scenario->settle();
			self::assertFalse(strpos($run->getErrorText(), 'RECURSION') !== false, $run->getErrorText());
			self::assertFalse(strpos($run->getErrorText(), 'Internal error') !== false, $run->getErrorText());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function templateFindings(AnalysisRun $run): string
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (strpos($line, '.latte:') !== false) {
				$findings[] = $line;
			}
		}

		return implode("\n", $findings);
	}

	/**
	 * @param array<string, string> $typeAliases
	 */
	private static function scenario(string $name, array $typeAliases): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'fileExtensions' => ['php', 'latte'],
					'typeAliases' => $typeAliases,
				],
			)->getConfigPath(),
		);
	}

}
