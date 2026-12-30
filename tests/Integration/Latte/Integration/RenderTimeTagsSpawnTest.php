<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function preg_match;
use function sort;
use function str_replace;
use function strpos;

/** Tags follow the tracing of filters; a way through a Latte\Engine of its own has only what it installs. */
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
			"bare.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'cache'. | Mails::bare() renders this template through a Latte\\Engine that does not register it.",
			"filtered.latte:1 orisai.nette.latte.unknownFilter Unknown Latte filter 'translate'. | Mails::filtered() renders this template through a Latte\\Engine that does not register it.",
			"late.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'note'. | Mails::late() registers it only after rendering the template.",
			"none.latte:1 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'note'.",
			"open.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'note' might not exist. | Its renderer Mails registers tags it cannot read in Mails::open(), so the tags of this template are not known completely.",
			"shared.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'cache' might not exist. | Mails::shared() renders this template through a Latte\\Engine that does not register it.",
			"some.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'note' might not exist. | Mails::some() registers it only conditionally.",
		];
		$expected[] = "ui.latte:1 orisai.nette.link.linkingClassOpaque Link destination 'default' is made by the control"
			. ' rendering the template, which is not known: the link is not checked.';
		if (!$latte3) {
			$expected[] = 'ui.latte:1 orisai.nette.latte.providerUnavailable {link}/n:href needs the uiControl provider, which is undefined here. | Mails::ui() renders this template through a Latte\\Engine that does not register it, so this macro fatals at runtime.';
		}

		sort($expected);
		self::assertSame($expected, $this->analyse());
	}

	public function testATagRegisteredForARenderOfAnUnknownFileMayExist(): void
	{
		$register = InstalledVersionsGuard::satisfies('latte/latte', '>=3.0')
			? '$latte->addExtension(new NoteExtension());'
			: "\$latte->addMacro('note', new Latte\\Macros\\MacroSet(\$latte->getCompiler()));";
		$this->project->write('src/Mails.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mails
{

	public function known(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/known.latte');
	}

}

PHP);
		$this->project->write('src/Files.php', <<<PHP
<?php declare(strict_types = 1);

final class Files
{

	public function unknown(string \$file): string
	{
		\$latte = new Latte\\Engine();
		$register

		return \$latte->renderToString(\$file);
	}

}

PHP);
		if (InstalledVersionsGuard::satisfies('latte/latte', '>=3.0')) {
			$this->project->write('src/NoteExtension.php', <<<'PHP'
<?php declare(strict_types = 1);

final class NoteExtension extends Latte\Extension
{

	public static function create(Latte\Compiler\Tag $tag): Latte\Compiler\Node
	{
		return new Latte\Compiler\Nodes\NopNode();
	}

	public function getTags(): array
	{
		return ['note' => [self::class, 'create']];
	}

}

PHP);
		}

		$this->project->write('src/known.latte', "{note}\n{other}\n");

		self::assertSame(
			[
				'Files.php:11 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | render argument of a'
					. ' Latte engine is not statically resolvable.',
				"known.latte:1 orisai.nette.latte.possiblyUnknownMacro Latte macro or attribute 'note' might not exist. | It is"
					. ' registered when Files::unknown() renders a template whose path is not known.',
				"known.latte:2 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'other'.",
			],
			$this->analyse(),
		);
	}

	public function testAnExtensionIsReadFromItsOwnGetterOfALineHoldingAnotherOne(): void
	{
		if (!InstalledVersionsGuard::satisfies('latte/latte', '>=3.0')) {
			self::markTestSkipped('Latte 3 extensions.');
		}

		$this->project->write('src/Mails.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mails
{

	public function known(): string
	{
		$latte = new Latte\Engine();
		$latte->addExtension(new OwnExtension());

		return $latte->renderToString(__DIR__ . '/known.latte');
	}

}

PHP);
		$this->project->write('src/OwnExtension.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OwnExtension extends Latte\Extension
{

	public static function create(Latte\Compiler\Tag $tag): Latte\Compiler\Node
	{
		return new Latte\Compiler\Nodes\NopNode();
	}

	public function getTags(): array { return ['own' => [self::class, 'create']]; } } final class DecoyExtension extends Latte\Extension { public function getTags(): array { return ['decoy' => [OwnExtension::class, 'create']]; } }

PHP);
		$this->project->write('src/known.latte', "{own}\n");

		self::assertSame([], $this->analyse());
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
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			// The vendor cache macro's generated code types differently across nette/caching versions.
			if (
				in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)
				|| (strpos((string) $message['identifier'], 'orisai.') !== 0 && preg_match(
					'~/(bare|shared)\.latte$~',
					$message['file'],
				) === 1)
			) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
