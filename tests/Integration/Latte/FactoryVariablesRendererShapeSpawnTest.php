<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use OriPhpstan\Nette\Latte\Rule\PathVariableRule;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function in_array;
use function sort;
use function sprintf;
use function strlen;
use function substr;
use function var_export;

// The variables Nette's template factory writes, read by the template of every way a presenter or a control renders
// it through its own template - setFile() and render(), getTemplate(), a local, render($file), a presenter's
// template - and of a template class the control declares (@property-read, the <Name>Template convention,
// formatTemplateClass()) or a presenter's <Name>Template. Without a template factory read the factory is taken to
// create Nette's DefaultTemplate: $control and $flashes are always there, a presenter's $presenter too. On
// nette/application 3.1 the other keys are untyped properties, null where unwritten; from 3.2 they are typed and
// absent where unwritten, so possibly undefined where the analysis cannot tell (a control's attachment, a container
// not read), undefined where the container proves the dependency unwired. A template class declaring none of them
// gives none; one declaring them is the contract.
final class FactoryVariablesRendererShapeSpawnTest extends BaseTestCase
{

	private const TEMPLATE = "{dump \$control}\n{dump \$presenter}\n{dump \$user}\n{dump \$baseUrl}\n{dump \$basePath}\n"
		. "{dump \$flashes}\n";

	private const VARIABLES = [1 => 'control', 2 => 'presenter', 3 => 'user', 4 => 'baseUrl', 5 => 'basePath', 6 => 'flashes'];

	private const CONTROLS = [
		'Plain' => 'PlainControl',
		'Attached' => 'AttachedControl',
		'NonFinal' => 'NonFinalControl',
		'GetTemplate' => 'GetTemplateControl',
		'Local' => 'LocalControl',
		'RenderArg' => 'RenderArgControl',
	];

	private const DEPENDENCIES = ['user' => 'Nette\\Security\\User', 'baseUrl' => 'Nette\\Http\\IRequest', 'basePath' => 'Nette\\Http\\IRequest'];

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function dataProjects(): iterable
	{
		foreach (['open', 'closed'] as $projectType) {
			foreach (['none', 'unwired', 'wired'] as $container) {
				yield "$projectType, container $container" => [$projectType, $container];
			}
		}
	}

	/**
	 * @dataProvider dataProjects
	 */
	public function testEveryRendererShapeGetsTheFactoryVariables(string $projectType, string $container): void
	{
		$typed = InstalledVersionsGuard::satisfies('nette/application', '>=3.2');
		$expected = [];
		foreach (self::VARIABLES as $line => $name) {
			$expected[] = self::undefined('ConventionBare', $line, $name);
			$expected[] = self::undefined('Named', $line, $name);
			if (!$typed) {
				continue;
			}

			foreach (['Presenter' => 'PlainPresenter'] + self::CONTROLS as $template => $class) {
				if ($name === 'presenter' && $template !== 'Presenter') {
					$expected[] = self::possiblyUndefined(
						$template,
						$line,
						$name,
						"The template factory sets it only while $class is attached to a presenter.",
					);
				} elseif (isset(self::DEPENDENCIES[$name]) && $container === 'none') {
					$expected[] = self::possiblyUndefined(
						$template,
						$line,
						$name,
						sprintf(
							'The template factory sets it only where the container wires %s, not known without'
							. ' orisai.nette.latte.templateFactoryContainerLoader.',
							self::DEPENDENCIES[$name],
						),
					);
				} elseif (isset(self::DEPENDENCIES[$name]) && $container === 'unwired') {
					$expected[] = self::undefined($template, $line, $name);
				}
			}
		}

		sort($expected);
		self::assertSame($expected, self::findings($projectType, $container));
	}

	private static function undefined(string $template, int $line, string $name): string
	{
		return sprintf('%s.latte:%d %s Undefined variable: $%s', $template, $line, PathVariableRule::UNDEFINED, $name);
	}

	private static function possiblyUndefined(string $template, int $line, string $name, string $tip): string
	{
		return sprintf(
			'%s.latte:%d %s Variable $%s might not be defined. | %s',
			$template,
			$line,
			PathVariableRule::POSSIBLY_UNDEFINED,
			$name,
			$tip,
		);
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $projectType, string $container): array
	{
		$project = ScratchProject::create('factory-variables-renderer-shape');
		try {
			$autoload = "<?php declare(strict_types = 1);\n\n";
			foreach (self::sources() as $name => $source) {
				$project->write("src/$name.php", "<?php declare(strict_types = 1);\n\n" . $source);
				$project->write("src/$name.latte", self::TEMPLATE);
				$autoload .= "require_once __DIR__ . '/$name.php';\n";
			}

			$project->write('src/autoload.php', $autoload);
			$latte = [
				'enabled' => true,
				'discovery' => ['enabled' => true, 'storePath' => $project->path('discovery')],
			];
			if ($container !== 'none') {
				$project->write('container.php', self::containerLoader($container === 'wired'));
				$latte['templateFactoryContainerLoader'] = $project->path('container.php');
			}

			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'projectType' => $projectType,
					'fileExtensions' => ['php', 'latte'],
					'bootstrapFiles' => [
						dirname(__DIR__, 3) . '/tests/autoload.php',
						$project->path('src/autoload.php'),
					],
					'excludePaths' => [$project->path('src/autoload.php')],
					'orisai' => ['nette' => ['latte' => $latte]],
				],
				['src'],
			);
			self::assertSame([], $result['errors'], $result['stderr']);

			$found = [];
			foreach ($result['messages'] as $message) {
				if (!in_array(
					$message['identifier'],
					[PathVariableRule::UNDEFINED, PathVariableRule::POSSIBLY_UNDEFINED],
					true,
				)) {
					continue;
				}

				$found[] = sprintf(
					'%s:%d %s %s',
					substr($message['file'], strlen($project->path('src/'))),
					$message['line'],
					$message['identifier'],
					$message['message'],
				);
			}

			sort($found);

			return $found;
		} finally {
			$project->cleanup();
		}
	}

	/**
	 * @return array<string, string>
	 */
	private static function sources(): array
	{
		$render = static fn (string $body): string => "\tpublic function render(): void\n\t{\n$body\t}\n\n";
		$setFile = static fn (string $template, string $via = '$this->template'): string => $render(
			"\t\t" . $via . "->setFile(__DIR__ . '/" . $template . ".latte');\n\t\t" . $via . "->render();\n",
		);
		$class = static fn (string $header, string $body, string $doc = ''): string => "$doc$header\n{\n\n$body}\n\n";
		$control = static fn (string $name, string $body, string $doc = ''): string => $class(
			"final class $name extends Nette\\Application\\UI\\Control",
			$body,
			$doc,
		);
		$templateClass = static fn (string $name, string $body): string => $class(
			"final class $name extends Nette\\Bridges\\ApplicationLatte\\Template",
			$body,
		);
		$declared = static fn (string $templateName): string => "/**\n * @property-read $templateName \$template\n */\n";
		$properties = "\tpublic Nette\\Application\\UI\\Control \$control;\n\n"
			. "\tpublic Nette\\Application\\UI\\Presenter \$presenter;\n\n"
			. "\tpublic Nette\\Security\\User \$user;\n\n"
			. "\tpublic string \$baseUrl;\n\n"
			. "\tpublic string \$basePath;\n\n"
			. "\t/** @var list<stdClass> */\n\tpublic array \$flashes = [];\n\n";

		return [
			'Plain' => $control('PlainControl', $setFile('Plain')),
			'Attached' => $control('AttachedControl', $setFile('Attached')),
			'NonFinal' => $class('class NonFinalControl extends Nette\\Application\\UI\\Control', $setFile('NonFinal')),
			'GetTemplate' => $control('GetTemplateControl', $setFile('GetTemplate', '$this->getTemplate()')),
			'Local' => $control('LocalControl', $render(
				"\t\t\$template = \$this->template;\n\t\t\$template->setFile(__DIR__ . '/Local.latte');\n"
					. "\t\t\$template->render();\n",
			)),
			'RenderArg' => $control('RenderArgControl', $render("\t\t\$this->template->render(__DIR__ . '/RenderArg.latte');\n")),
			'Presenter' => $class(
				'final class PlainPresenter extends Nette\\Application\\UI\\Presenter',
				"\tpublic function renderDefault(): void\n\t{\n\t\t\$this->template->setFile(__DIR__ . '/Presenter.latte');\n\t}\n\n"
					. "\tprotected function createComponentAttached(): AttachedControl\n\t{\n\t\treturn new AttachedControl();\n\t}\n\n",
			),
			'Convention' => $templateClass('ConventionTemplate', $properties)
				. $control('ConventionControl', $setFile('Convention')),
			'ConventionBare' => $templateClass('ConventionBareTemplate', '')
				. $control('ConventionBareControl', $setFile('ConventionBare')),
			'Named' => $templateClass('NamedTemplate', '')
				. $class(
					'final class NamedPresenter extends Nette\\Application\\UI\\Presenter',
					"\tpublic function renderDefault(): void\n\t{\n\t\t\$this->template->setFile(__DIR__ . '/Named.latte');\n\t}\n\n",
				),
			'Formatted' => $templateClass('FormattedTpl', $properties)
				. $control(
					'FormattedControl',
					"\tpublic function formatTemplateClass(): string\n\t{\n\t\treturn FormattedTpl::class;\n\t}\n\n"
						. $setFile('Formatted'),
				),
			'Annotated' => $templateClass('AnnotatedTpl', $properties)
				. $control('AnnotatedControl', $setFile('Annotated'), $declared('AnnotatedTpl')),
		];
	}

	private static function containerLoader(bool $wired): string
	{
		$wiring = $wired
			? "new Nette\\Http\\Request(new Nette\\Http\\UrlScript('http://example.com/')),\n"
				. "\t\t\t\tnew Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Includes\\Fixtures\\App\\FactoryVarsUserService(),\n"
			: "null,\n\t\t\t\tnull,\n";

		return "<?php declare(strict_types = 1);\n\n"
			. 'require_once ' . var_export(dirname(__DIR__, 3) . '/tests/autoload.php', true) . ";\n\n"
			. "return new class extends Nette\\DI\\Container\n{\n\n"
			. "\tpublic function getByType(string \$type, bool \$throw = true): ?object\n\t{\n"
			. "\t\t\$factory = Tests\\OriPhpstan\\Nette\\Toolkit\\TemplateFactories::create(\n"
			. "\t\t\t\tnew Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\FixtureBridgeLatteFactory(),\n"
			. "\t\t\t\t$wiring\t\t);\n\n"
			. "\t\treturn \$factory instanceof \$type ? \$factory : null;\n\t}\n\n};\n";
	}

}
