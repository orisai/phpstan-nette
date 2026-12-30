<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;
use function strpos;

/**
 * A render of a file the analysis does not know is reported, links no template and makes only the variables it passes
 * possibly defined in the templates other renders do not give them.
 */
final class OpenRenderSpawnTest extends BaseTestCase
{

	private const OPAQUE = ' orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | ';

	private const ENGINE = self::OPAQUE . 'render argument of a Latte engine is not statically resolvable.';

	private const SET_FILE = self::OPAQUE . 'setFile argument is not statically resolvable.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('open-render');
		$this->project->write('src/KnownRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class KnownRenderer
{

	public function show(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/shared.latte', ['a' => 1]);
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnEngineRenderOfAnUnknownFileIsReportedAndMayPassItsVariables(): void
	{
		$this->project->write('src/OpenRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OpenRenderer
{

	private string $file;

	public function __construct(string $file)
	{
		$this->file = $file;
	}

	public function show(): string
	{
		return (new Latte\Engine())->renderToString($this->file, ['a' => 1, 'b' => 2]);
	}

	public function either(bool $first): string
	{
		return (new Latte\Engine())->renderToString(
			$first ? $this->file : __DIR__ . '/either.latte',
			['fromEither' => 1],
		);
	}

	/**
	 * @param array<string, int> $parameters
	 */
	public function unspelled(array $parameters): string
	{
		return (new Latte\Engine())->renderToString($this->file, $parameters);
	}

}

PHP);
		$this->project->write(
			'src/shared.latte',
			"{\$a + 1}\n{\$b}\n{\$fromEither}\n{\$neither}\n{ifset \$b}{\$b}{/ifset}\n",
		);
		$this->project->write('src/either.latte', "{\$fromEither + 1}\n");
		$this->project->write('src/orphan.latte', "{\$b}\n");

		self::assertSame(
			[
				'OpenRenderer.php:15' . self::ENGINE,
				'OpenRenderer.php:20' . self::ENGINE,
				'OpenRenderer.php:31' . self::ENGINE,
				'orphan.latte:1 orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.',
				'shared.latte:2 variable.undefined Variable $b might not be defined. | It is assigned when OpenRenderer::show() renders a template whose path is not known.',
				'shared.latte:3 variable.undefined Variable $fromEither might not be defined. | It is assigned when OpenRenderer::either() renders a template whose path is not known.',
				'shared.latte:4 variable.undefined Undefined variable: $neither',
			],
			$this->analyse('either.latte'),
		);
	}

	public function testATemplateObjectOfAnUnknownFileMayPassItsVariables(): void
	{
		$this->project->write('src/OpenControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OpenControl extends Nette\Application\UI\Control
{

	public string $file = '';

	public function render(): void
	{
		$this->template->fromControl = 1;
		$this->template->setFile($this->file);
		$this->template->render();
		echo (new Latte\Engine())->renderToString($this->file, ['fromEngine' => 1]);
	}

}

PHP);
		$this->project->write('src/shared.latte', "{\$fromControl}\n{\$fromEngine}\n{\$neither}\n");

		self::assertSame(
			[
				'OpenControl.php:11' . self::SET_FILE,
				'OpenControl.php:13' . self::ENGINE,
				'shared.latte:1 variable.undefined Variable $fromControl might not be defined. | It is assigned when OpenControl::render() renders a template whose path is not known.',
				'shared.latte:2 variable.undefined Variable $fromEngine might not be defined. | It is assigned when OpenControl::render() renders a template whose path is not known.',
				'shared.latte:3 variable.undefined Undefined variable: $neither',
			],
			$this->analyse(),
		);
	}

	public function testAnAbstractControlLeavesTheFileToItsSubclasses(): void
	{
		$this->project->write('src/BaseControl.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class BaseControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		echo (new Latte\Engine())->renderToString($this->file(), ['named' => 1]);
	}

	abstract protected function file(): string;

}

PHP);
		$this->project->write('src/NamingControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class NamingControl extends BaseControl
{

	protected function file(): string
	{
		return __DIR__ . '/named.latte';
	}

}

PHP);
		$this->project->write('src/named.latte', "{\$named + 1}\n");
		$this->project->write('src/shared.latte', "{\$named}\n");

		self::assertSame(
			['shared.latte:1 variable.undefined Undefined variable: $named'],
			$this->analyse(),
		);
	}

	public function testAnInheritedEngineRenderIsReportedOnTheAbstractClassDeclaringIt(): void
	{
		$this->project->write('src/BaseRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class BaseRenderer
{

	public function show(): string
	{
		return (new Latte\Engine())->renderToString($this->file(), ['named' => 1]);
	}

	abstract protected function file(): string;

}

PHP);
		$this->project->write('src/shared.latte', "{\$named}\n");

		self::assertSame(
			[
				'BaseRenderer.php:8' . self::ENGINE,
				'shared.latte:1 variable.undefined Variable $named might not be defined. | It is assigned when BaseRenderer::show() renders a template whose path is not known.',
			],
			$this->analyse(),
		);
	}

	public function testATemplateNothingRendersIsOpenWhereARenderMayBeOfIt(): void
	{
		$this->project->write('src/KnownRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class KnownRenderer
{

	public function show(string $file): string
	{
		return (new Latte\Engine())->renderToString($file, ['a' => 1]);
	}

}

PHP);
		$this->project->write('src/shared.latte', "{\$a}\n{\$neither}\n");

		self::assertSame(
			[
				'KnownRenderer.php:8' . self::ENGINE,
				'shared.latte:1 variable.undefined Variable $a might not be defined. | KnownRenderer::show() renders a template whose path is not known, which may be this one, so its variables are not known completely.',
				'shared.latte:2 variable.undefined Variable $neither might not be defined. | KnownRenderer::show() renders a template whose path is not known, which may be this one, so its variables are not known completely.',
			],
			$this->analyse(),
		);
	}

	public function testAnEngineRenderOfAnUnknownFileMayHaveTheFiltersAndFunctionsItRegisters(): void
	{
		$this->project->write('src/OpenRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OpenRenderer
{

	public function show(string $file): string
	{
		$latte = new Latte\Engine();
		$latte->addFilter('shout', static function (string $value): string {
			return $value . '!';
		});
		$latte->addFunction('shouted', static function (string $value): string {
			return $value . '!';
		});

		return $latte->renderToString($file);
	}

}

PHP);
		$this->project->write('src/shared.latte', "{='a'|shout}\n{=shouted('a')}\n{='a'|whisper}\n");

		$reason = ' might not exist. | It is registered when OpenRenderer::show() renders a template whose path is not known.';
		self::assertSame(
			[
				"shared.latte:1 orisai.nette.latte.possiblyUnknownFilter Latte filter 'shout'" . $reason,
				"shared.latte:2 orisai.nette.latte.possiblyUnknownFunction Latte function 'shouted'" . $reason,
				"shared.latte:3 orisai.nette.latte.unknownFilter Unknown Latte filter 'whisper'.",
			],
			$this->analyse('OpenRenderer.php'),
		);
	}

	public function testARenderOfAPatternMatchingTooManyTemplatesIsReported(): void
	{
		for ($i = 0; $i <= 64; $i++) {
			$this->project->write("src/parts/part$i.latte", "a\n");
		}

		$this->project->write('src/OpenRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OpenRenderer
{

	public function show(string $name): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/parts/part' . $name . '.latte', ['b' => 1]);
	}

}

PHP);
		$this->project->write('src/shared.latte', "{\$a}{\$b}{\$c}\n");

		$orphans = [];
		$findings = [];
		foreach ($this->analyse() as $finding) {
			if (strpos($finding, 'orisai.nette.latte.orphanTemplate') === false) {
				$findings[] = $finding;
			} else {
				$orphans[] = $finding;
			}
		}

		self::assertCount(65, $orphans);
		self::assertSame(
			[
				'OpenRenderer.php:8' . self::OPAQUE . "the path 'src/parts/part*.latte' matches more than 64 templates, so none"
					. ' of them is known to be rendered.',
				'shared.latte:1 variable.undefined Undefined variable: $c',
				'shared.latte:1 variable.undefined Variable $b might not be defined. | It is assigned when OpenRenderer::show()'
					. " renders one of the more than 64 templates 'src/parts/part*.latte' matches.",
			],
			$findings,
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(?string $without = null): array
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
			$finding = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
			if (
				strpos((string) $message['identifier'], 'shipmonk.') !== 0
				// nette/application 3.1 types the template property as Template|stdClass.
				&& $message['identifier'] !== 'method.nonObject'
				&& ($without === null || strpos($finding, $without . ':') !== 0)
			) {
				$findings[] = $finding;
			}
		}

		sort($findings);

		return $findings;
	}

}
