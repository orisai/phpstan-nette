<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes;

use Generator;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Latte\Sandbox\SecurityPolicy;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes\Fixtures\LinkingControl;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use function assert;
use function strpos;
use function trim;

/**
 * What a template reached from the one a control renders has of that control: the provider the tags link and create
 * components through crosses every construct, the variables of the template factory only those handing on the variables.
 */
final class RendererAcrossIncludesParityTest extends BaseTestCase
{

	private const PARTIAL = '{link go!}|{isset($control) ? variable : none}|{isset($flashes) ? variable : none}';

	/**
	 * @dataProvider provideConstructs
	 */
	public function testTheRendererCrosses(string $source, string $partial, string $expected): void
	{
		if (strpos($source, '{sandbox') === 0 && InstalledVersionsGuard::satisfies('latte/latte', '>=2.11.8 <3.0')) {
			$this->expectException(LogicException::class);
			$this->expectExceptionMessage('Sandbox is disabled');
		}

		self::assertSame($expected, $this->render(['main' => $source, 'part.latte' => $partial]));
	}

	/**
	 * @return Generator<string, array{string, string, string}>
	 */
	public function provideConstructs(): Generator
	{
		$all = 'link(go!)|variable|variable';
		$provider = 'link(go!)|none|none';

		yield 'an include without arguments' => ["{include 'part.latte'}", self::PARTIAL, $all];
		yield 'an include with arguments' => ["{include 'part.latte', other: 1}", self::PARTIAL, $all];
		yield 'an include with blocks' => ["{include 'part.latte' with blocks}", self::PARTIAL, $all];
		yield 'an include in a block' => ["{block b}{include 'part.latte'}{/block}", self::PARTIAL, $all];
		yield 'an include in a define' => ["{define d}{include 'part.latte'}{/define}{include d}", self::PARTIAL, $all];
		yield 'a block of a file' => ["{include b from 'part.latte'}", '{define b}' . self::PARTIAL . '{/define}', $all];
		yield 'an import' => ["{import 'part.latte'}{include b}", '{define b}' . self::PARTIAL . '{/define}', $all];
		yield 'a layout' => ["{layout 'part.latte'}{block b}{/block}", self::PARTIAL, $all];
		yield 'an embed' => ["{embed 'part.latte'}{/embed}", self::PARTIAL, $provider];
		yield 'a sandbox' => ["{sandbox 'part.latte'}", self::PARTIAL, $provider];
		yield 'a sandbox handing the control on' => [
			"{sandbox 'part.latte', control: \$control}",
			self::PARTIAL,
			'link(go!)|variable|none',
		];
	}

	/**
	 * @param array<string, string> $templates
	 */
	private function render(array $templates): string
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
				$engine = InstalledVersionsGuard::latteMajor() === 3
					? (new UiLatteFactory())->create($control)
					: new Engine();
				$engine->setLoader(new StringLoader($this->templates));

				$policy = SecurityPolicy::createSafePolicy();
				$policy->allowTags(['link', '=']);
				$engine->setPolicy($policy);

				return $engine;
			}

		});

		$template = $factory->createTemplate(new LinkingControl());
		assert($template instanceof DefaultTemplate);

		return trim($template->renderToString('main'));
	}

}
