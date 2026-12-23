<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes;

use Generator;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Latte\Sandbox\SecurityPolicy;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Bridges\FormsLatte\FormMacros;
use Nette\Bridges\FormsLatte\FormsExtension;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes\Fixtures\FormControl;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use Throwable;
use function assert;
use function ob_end_clean;
use function ob_get_level;
use function preg_match_all;

/**
 * What form tags of a template reached from the one a control renders read: the form of that control where they open
 * one, the form open at the place of the tag reaching the template where they do not.
 */
final class FormAcrossIncludesParityTest extends BaseTestCase
{

	private const OPENS = '{form edit}{input name}{/form}';

	private const FIELDS = '{input name}';

	/**
	 * @param list<string> $expected the HTML names of the rendered fields
	 *
	 * @dataProvider provideConstructs
	 */
	public function testTheFormCrosses(string $source, string $partial, array $expected): void
	{
		self::assertSame($expected, $this->render(['main' => $source, 'part.latte' => $partial]));
	}

	/**
	 * @return Generator<string, array{string, string, list<string>}>
	 */
	public function provideConstructs(): Generator
	{
		$openings = [
			'opened in the partial' => ['', self::OPENS, ''],
			'opened around the tag' => ['{form edit}', self::FIELDS, '{/form}'],
		];
		foreach ($openings as $where => [$open, $body, $close]) {
			yield "an include, $where" => ["$open{include 'part.latte'}$close", $body, ['name']];
			yield "an include with arguments, $where" => ["$open{include 'part.latte', other: 1}$close", $body, ['name']];
			yield "an include with blocks, $where" => ["$open{include 'part.latte' with blocks}$close", $body, ['name']];
			yield "an include in a block, $where" => ["$open{block b}{include 'part.latte'}{/block}$close", $body, ['name']];
			yield "an include in a define, $where" => [
				"{define d}{include 'part.latte'}{/define}$open{include d}$close",
				$body,
				['name'],
			];

			yield "a block of a file, $where" => ["$open{include b from 'part.latte'}$close", "{define b}$body{/define}", ['name']];
			yield "an import, $where" => ["{import 'part.latte'}$open{include b}$close", "{define b}$body{/define}", ['name']];
			yield "an embed, $where" => ["$open{embed 'part.latte'}{/embed}$close", $body, ['name']];
			yield "a block of an embed, $where" => [
				"$open{embed 'part.latte'}{block b}$body{/block}{/embed}$close",
				'{block b}{/block}',
				['name'],
			];

			yield "a sandbox, $where" => ["$open{sandbox 'part.latte'}$close", $body, ['name']];
		}

		yield 'a layout' => ["{layout 'part.latte'}{block b}{/block}", self::OPENS, ['name']];
		yield 'a block the layout renders in its form' => [
			"{layout 'part.latte'}{block b}{input name}{/block}",
			'{form edit}{include b}{/form}',
			['name'],
		];

		yield 'a block replacing the one in the form of the layout' => [
			"{layout 'part.latte'}{block b}{input name}{/block}",
			'{form edit}{block b}{/block}{/form}',
			['name'],
		];

		yield 'a define called in a form' => ['{define d}{input name}{/define}{form edit}{include d}{/form}', '', ['name']];
		yield 'a define called in another form' => [
			'{form edit}{define d}{input title}{/define}{/form}{form other}{include d}{/form}',
			'',
			['title'],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider provideTags
	 */
	public function testEveryTagReadsTheOpenForm(string $source, string $partial, array $expected): void
	{
		self::assertSame($expected, $this->render(['main' => $source, 'part.latte' => $partial]));
	}

	/**
	 * @return Generator<string, array{string, string, list<string>}>
	 */
	public function provideTags(): Generator
	{
		$main = "{form edit}{include 'part.latte'}{/form}";

		yield 'n:name' => [$main, '<input n:name="name">', ['name']];
		yield 'label' => [$main, '{label name /}{input name}', ['name']];
		yield 'inputError' => [$main, '{inputError name}{input name}', ['name']];
		yield 'formContainer in the partial' => [
			$main,
			'{formContainer address}{input street}{/formContainer}',
			['address[street]'],
		];

		yield 'formContainer around the include' => [
			"{form edit}{formContainer address}{include 'part.latte'}{/formContainer}{/form}",
			'{input street}',
			['address[street]'],
		];

		yield 'formContext around the include' => ["{formContext edit}{include 'part.latte'}{/formContext}", '{input name}', ['name']];
		yield 'formContext in the partial' => ["{include 'part.latte'}", '{formContext edit}{input name}{/formContext}', ['name']];
		yield 'form n:name around the include' => ["<form n:name=\"edit\">{include 'part.latte'}</form>", '{input name}', ['name']];
		yield 'form n:name in the partial' => ["{include 'part.latte'}", '<form n:name="edit">{input name}</form>', ['name']];
		yield 'after the form' => ["{form edit}{/form}{include 'part.latte'}", '{input name}', ['error']];
		yield 'a field the form lacks' => [$main, '{input gone}', ['error']];
	}

	/**
	 * @param array<string, string> $templates
	 * @return list<string>
	 */
	private function render(array $templates): array
	{
		$factory = new TemplateFactory(new class ($templates) implements LatteFactory {

			/** @var array<string, string> */
			private array $templates;

			/**
			 * @param array<string, string> $templates
			 */
			public function __construct(array $templates)
			{
				$this->templates = $templates;
			}

			public function create(?Control $control = null): Engine
			{
				if (InstalledVersionsGuard::latteMajor() === 3) {
					$engine = (new UiLatteFactory())->create($control);
					$engine->addExtension(new FormsExtension());
				} else {
					$engine = new Engine();
					$engine->onCompile[] = static function (Engine $engine): void {
						FormMacros::install($engine->getCompiler());
					};
				}

				$engine->setLoader(new StringLoader($this->templates));

				$policy = SecurityPolicy::createSafePolicy();
				$policy->allowTags(['form', 'input', '=']);
				$engine->setPolicy($policy);

				return $engine;
			}

		});

		$template = $factory->createTemplate(new FormControl());
		assert($template instanceof DefaultTemplate);

		$level = ob_get_level();
		try {
			$html = $template->renderToString('main');
		} catch (Throwable $e) {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}

			return ['error'];
		}

		preg_match_all('~<input type="text" name="([^"]+)"|<input[^>]* name="((?!_)[^"]+)"[^>]*>~', $html, $matches);
		$names = [];
		foreach ($matches[1] as $i => $name) {
			$names[] = $name !== '' ? $name : $matches[2][$i];
		}

		return $names;
	}

}
