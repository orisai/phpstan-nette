<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

// Tags follow the tracing of filters: registered on the engine of every way before the render is known, on some ways
// or by a registration the trace cannot read possibly unknown, only afterwards or on no way unknown; a way through a
// Latte\Engine of its own has only what it installs - tags, providers and the configured engine's filters.
final class RenderTimeTagsSpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'method.dynamicName',
		'deadCode.unreachable',
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'missingType.iterableValue',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('render-time-tags');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTagsRegisteredOnTheEngineOfEachWay(): void
	{
		$latte3 = InstalledVersionsGuard::satisfies('latte/latte', '>=3.0');
		$this->project->write('src/Mails.php', $latte3 ? self::latte3Mails() : self::latte2Mails());
		$this->project->write('src/SharedControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class SharedControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/shared.latte');
		$template->render();
	}

}

PHP);
		foreach (['known', 'some', 'late', 'open', 'none'] as $name) {
			$this->project->write("src/$name.latte", "{note}\n");
		}

		$this->project->write('src/bare.latte', "{cache}x{/cache}\n");
		$this->project->write('src/shared.latte', "{cache}x{/cache}\n");
		$this->project->write('src/ui.latte', "<a n:href=\"default\">x</a>\n");
		$this->project->write('src/filtered.latte', "{='x'|translate}\n");

		$expected = [
			"bare.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'cache' - Mails::bare() renders this template through a Latte\\Engine that does not register it.",
			"filtered.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter 'translate' - Mails::filtered() renders this template through a Latte\\Engine that does not register it.",
			"late.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'note' - Mails::late() registers it only after rendering the template.",
			"none.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'note'.",
			"open.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'note' might not exist - its renderer Mails registers tags it cannot read in Mails::open(), so the tags of this template are not known completely.",
			"shared.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'cache' might not exist - Mails::shared() renders this template through a Latte\\Engine that does not register it.",
			"some.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'note' might not exist - Mails::some() registers it only conditionally.",
		];
		if (!$latte3) {
			foreach (['bare', 'shared'] as $cached) {
				$expected[] = "$cached.latte:1 argument.type Parameter #1 \$parents of static method Nette\\Bridges\\CacheLatte\\CacheMacro::endCache() expects array<Nette\\Caching\\OutputHelper>, array|null given.";
				$expected[] = "$cached.latte:1 argument.type Parameter #1 \$parents of static method Nette\\Bridges\\CacheLatte\\CacheMacro::rollback() expects array<Nette\\Caching\\OutputHelper>, array|null given.";
				$expected[] = "$cached.latte:1 if.condNotBoolean Only booleans are allowed in an if condition, Nette\\Caching\\OutputHelper|stdClass|null given.";
			}

			$expected[] = 'ui.latte:1 orisai.nette.latte.providerUnavailable {link}/n:href needs the uiControl provider, but Mails::ui() renders this template through a Latte\\Engine that does not register it - uiControl is undefined here, so this macro fatals at runtime.';
		}

		sort($expected);
		self::assertSame($expected, $this->analyse());
	}

	private static function latte2Mails(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class Mails
{

	/** @var callable(Latte\Engine): void */
	private $handler;

	/**
	 * @param callable(Latte\Engine): void $handler
	 */
	public function __construct(callable $handler)
	{
		$this->handler = $handler;
	}

	public function known(): string
	{
		$latte = new Latte\Engine();
		$latte->onCompile[] = static function (Latte\Engine $latte): void {
			$set = new Latte\Macros\MacroSet($latte->getCompiler());
			$set->addMacro('note', 'echo 1;');
		};

		return $latte->renderToString(__DIR__ . '/known.latte');
	}

	public function some(bool $note): string
	{
		$latte = new Latte\Engine();
		if ($note) {
			$latte->addMacro('note', new Latte\Macros\MacroSet($latte->getCompiler()));
		}

		return $latte->renderToString(__DIR__ . '/some.latte');
	}

	public function late(): string
	{
		$latte = new Latte\Engine();
		$html = $latte->renderToString(__DIR__ . '/late.latte');
		$latte->addMacro('note', new Latte\Macros\MacroSet($latte->getCompiler()));

		return $html;
	}

	public function open(): string
	{
		$latte = new Latte\Engine();
		$latte->onCompile[] = $this->handler;

		return $latte->renderToString(__DIR__ . '/open.latte');
	}

	public function none(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/none.latte');
	}

	public function bare(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/bare.latte');
	}

	public function shared(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/shared.latte');
	}

	public function ui(): string
	{
		$latte = new Latte\Engine();
		$latte->onCompile[] = static function (Latte\Engine $latte): void {
			Nette\Bridges\ApplicationLatte\UIMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/ui.latte');
	}

	public function filtered(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/filtered.latte');
	}

}

PHP;
	}

	private static function latte3Mails(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class NoteExtension extends Latte\Extension
{

	public function getTags(): array
	{
		return ['note' => [self::class, 'create']];
	}

	public static function create(Latte\Compiler\Tag $tag): Latte\Compiler\Node
	{
		return new Latte\Compiler\Nodes\NopNode();
	}

}

final class Mails
{

	private Latte\Extension $extension;

	public function __construct(Latte\Extension $extension)
	{
		$this->extension = $extension;
	}

	public function known(): string
	{
		$latte = new Latte\Engine();
		$latte->addExtension(new NoteExtension());

		return $latte->renderToString(__DIR__ . '/known.latte');
	}

	public function some(bool $note): string
	{
		$latte = new Latte\Engine();
		if ($note) {
			$latte->addExtension(new NoteExtension());
		}

		return $latte->renderToString(__DIR__ . '/some.latte');
	}

	public function late(): string
	{
		$latte = new Latte\Engine();
		$html = $latte->renderToString(__DIR__ . '/late.latte');
		$latte->addExtension(new NoteExtension());

		return $html;
	}

	public function open(): string
	{
		$latte = new Latte\Engine();
		$latte->addExtension($this->extension);

		return $latte->renderToString(__DIR__ . '/open.latte');
	}

	public function none(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/none.latte');
	}

	public function bare(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/bare.latte');
	}

	public function shared(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/shared.latte');
	}

	public function ui(): string
	{
		$latte = new Latte\Engine();
		$latte->addExtension(new Nette\Bridges\ApplicationLatte\UIExtension(null));

		return $latte->renderToString(__DIR__ . '/ui.latte');
	}

	public function filtered(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/filtered.latte');
	}

}

PHP;
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
							'firstPartyPaths' => [$this->project->path('src')],
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
