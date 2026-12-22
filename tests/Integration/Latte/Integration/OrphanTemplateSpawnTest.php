<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

/** A template nothing live renders reports the orphan finding and what holds however it is rendered. */
final class OrphanTemplateSpawnTest extends BaseTestCase
{

	private const BODY = "{\$a}{\$user->id}{\$x|renderFilter}{\$x|noSuchFilter}{=noSuchFunction()}{control child}{link this}\n"
		. "{ifset \$b}{\$b}{/ifset}{=\$c ?? 1}{include #nowhere}\n"
		. "{include 'missing.latte'}{noSuchTag}{=strlen(1)}{=NoSuchClass::run()}\n";

	private const ORPHAN = 'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('orphan-template');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnOrphanReportsOnlyWhatHoldsHoweverItIsRendered(): void
	{
		$this->project->write('src/Renderers.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Uncalled
{

	private Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory;

	public function __construct(Nette\Bridges\ApplicationLatte\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function show(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->addFilter('renderFilter', fn (string $s): string => $s);
		$t->setFile(__DIR__ . '/uncalled.latte');
		$t->render();
	}

}

final class LiveControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->a = 1;
		$this->template->render(__DIR__ . '/live.latte');
	}

}

PHP);
		$this->project->write('src/Conv/BaseControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Conv;

abstract class BaseControl extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->setFile($this->templatePath());
		$this->template->render();
	}

	protected function templatePath(): string
	{
		$reflector = new \ReflectionClass($this);

		return dirname((string) $reflector->getFileName()) . '/' . lcfirst($reflector->getShortName()) . '.latte';
	}

}

PHP);
		$this->project->write('src/Conv/WidgetControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Conv;

final class WidgetControl extends BaseControl
{

}

PHP);
		$this->project->write('src/Conv/widgetControl.latte', "<p>widget</p>\n");
		$this->project->write('src/Conv/stray.latte', "{\$a}\n");
		$this->project->write('src/live.latte', "{\$a}{\$z}\n");
		$this->project->write('src/nobody.latte', self::BODY);
		$this->project->write('src/uncalled.latte', self::BODY);
		$this->project->write('src/includer.latte', "{include 'part.latte', x: 'str'}\n");
		$this->project->write('src/part.latte', "{\$x + 1}{var \$s = 'a'}{\$s + 1}\n");
		$this->project->write('src/typed.latte', "{parameters int \$n}\n{\$n}{\$z}\n");
		$this->project->write('src/syntax.latte', "{\$a}{if\n");

		$kept = static fn (string $file): array => [
			"$file.latte:3 argument.type Parameter #1 \$string of function strlen expects string, int given.",
			"$file.latte:3 class.notFound Call to static method run() on an unknown class NoSuchClass.",
			"$file.latte:3 orisai.nette.latte.unknownInclude Include target 'src/missing.latte' does not exist.",
			"$file.latte:3 orisai.nette.latte.unknownMacro Unknown Latte macro or attribute 'noSuchTag'.",
		];
		$expected = [
			// A directory holding a convention candidate may hold any name the convention builds: not certainly an orphan.
			'Conv/stray.latte:1 ' . self::ORPHAN,
			'Conv/stray.latte:1 variable.undefined Variable $a might not be defined. | Conv\BaseControl::render() renders a template whose path is not known, which may be this one, so its variables are not known completely.',
			'includer.latte:1 ' . self::ORPHAN,
			'live.latte:1 variable.undefined Undefined variable: $z',
			'nobody.latte:1 ' . self::ORPHAN,
			...$kept('nobody'),
			// What an orphan includer passes is not checked: only the template's own {var}.
			'part.latte:1 binaryOp.invalid Binary operation "+" between \'a\' and 1 results in an error.',
			'part.latte:1 ' . self::ORPHAN . ' | Included only from templates that are themselves unreachable: src/includer.latte.',
			'syntax.latte:1 ' . self::ORPHAN,
			'syntax.latte orisai.nette.latte.parseError',
			'typed.latte:1 ' . self::ORPHAN,
			'typed.latte:2 variable.undefined Undefined variable: $z',
			'uncalled.latte:1 ' . self::ORPHAN . ' | It is rendered only by Uncalled::show(), which no call that may run enters.',
			...$kept('uncalled'),
		];
		sort($expected);

		self::assertSame($expected, $this->analyse());
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
								'formulas' => ['Conv\\BaseControl' => 'dirname-lcfirst'],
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
			// nette/application 3.1's template property is `Template|stdClass`, which a call on it is told.
			if (in_array(
				$message['identifier'],
				['shipmonk.deadMethod', 'shipmonk.deadProperty', 'method.nonObject'],
				true,
			)) {
				continue;
			}

			$tip = $message['identifier'] === 'orisai.nette.latte.orphanTemplate'
				? $this->project->tipOf($message['file'], $message['line'], $message['message'])
				: null;
			// The line of a parse error is where the Latte version notices it.
			$parseError = $message['identifier'] === 'orisai.nette.latte.parseError';
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file'])
				. ($parseError ? '' : ':' . $message['line'])
				. ' ' . $message['identifier']
				. ($parseError ? '' : ' ' . $message['message'] . ($tip === null ? '' : ' | ' . $tip));
		}

		sort($findings);

		return $findings;
	}

}
