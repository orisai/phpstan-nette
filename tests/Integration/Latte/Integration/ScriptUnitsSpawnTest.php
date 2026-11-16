<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

// Functions and the top level of a script are traced units like methods: a first-party function a body calls is
// entered with its arguments bound, so what it does to a template object passed to it lands on the caller's object,
// and a file's top-level statements render as a way of their own, named by the file.
final class ScriptUnitsSpawnTest extends BaseTestCase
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
		$this->project = ScratchProject::create('script-units');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAFunctionWritesOnTheTemplateItIsPassed(): void
	{
		$this->project->write('src/functions.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Helpers;

function fill(\Nette\Bridges\ApplicationLatte\DefaultTemplate $template, int $count): void
{
	$template->count = $count;
	if ($count > 1) {
		$template->plural = true;
	}

	tag($template);
}

function tag(\Nette\Bridges\ApplicationLatte\DefaultTemplate $template): void
{
	$template->tagged = 'x';
}

function unrelated(\Nette\Bridges\ApplicationLatte\DefaultTemplate $template): void
{
	$template->never = 1;
}

PHP);
		$this->project->write('src/BoxControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class BoxControl extends Nette\Application\UI\Control
{

	public function render(bool $wide): void
	{
		\Helpers\fill($this->template, 3);
		if ($wide) {
			$this->stamp($this->template);
		}

		$this->template->render(__DIR__ . '/box.latte');
	}

	private function stamp(Nette\Bridges\ApplicationLatte\DefaultTemplate $template): void
	{
		$template->stamped = 1;
	}

}

PHP);
		$this->project->write(
			'src/box.latte',
			"{\$count->x}\n{\$plural}\n{\$tagged->x}\n{\$stamped}\n{\$never}\n",
		);

		self::assertSame(
			[
				'box.latte:1 property.nonObject Cannot access property $x on int.',
				'box.latte:2 orisai.nette.latte.possiblyUndefinedVariable Variable $plural might not be defined. | BoxControl::render() assigns it only conditionally in Helpers\fill().',
				'box.latte:3 property.nonObject Cannot access property $x on string.',
				'box.latte:4 orisai.nette.latte.possiblyUndefinedVariable Variable $stamped might not be defined. | BoxControl::render() assigns it only conditionally.',
				'box.latte:5 variable.undefined Undefined variable: $never',
			],
			$this->analyse(),
		);
	}

	public function testAScriptRendersAsAWayOfItsOwn(): void
	{
		$this->project->write('src/Article.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Article
{

	public function getTitle(): string
	{
		return '';
	}

}

PHP);
		$this->project->write('src/scripts/send.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @var Article $article */
$article = load();
$latte = new Latte\Engine();
echo $latte->renderToString(__DIR__ . '/../mail.latte', ['article' => $article, 'sender' => 'x']);

function load(): object
{
	return new Article();
}

function notify(): string
{
	return (new Latte\Engine())->renderToString(__DIR__ . '/../mail.latte', ['article' => new Article()]);
}

PHP);
		$this->project->write('src/Mailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mailer
{

	public function send(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/mail.latte', ['article' => new Article()]);
	}

}

PHP);
		$this->project->write('src/mail.latte', "{\$article->getTitle()}\n{\$article->x}\n{\$sender->x}\n");

		self::assertSame(
			[
				'mail.latte:2 property.notFound Access to an undefined property Article::$x.',
				'mail.latte:3 orisai.nette.latte.possiblyUndefinedVariable Variable $sender might not be defined. | It is assigned when src/scripts/send.php renders this template, but not when Mailer::send() does.',
				'mail.latte:3 property.nonObject Cannot access property $x on string.',
			],
			$this->analyse(),
		);
	}

	public function testAnIncludeLeavesTheTemplateOfALocalOpen(): void
	{
		$this->project->write('src/scripts/page.php', <<<'PHP'
<?php declare(strict_types = 1);

$latte = new Latte\Engine();
include __DIR__ . '/setup.php';
$latte->render(__DIR__ . '/../page.latte', ['known' => 1]);

PHP);
		$this->project->write('src/scripts/setup.php', <<<'PHP'
<?php declare(strict_types = 1);

$prepared = true;

PHP);
		$this->project->write('src/page.latte', "{\$known->x}\n{\$set}\n");

		self::assertSame(
			[
				'page.latte:1 property.nonObject Cannot access property $x on int.',
				'page.latte:2 orisai.nette.latte.possiblyUndefinedVariable Variable $set might not be defined. | Its renderer src/scripts/page.php includes a file the trace does not follow in src/scripts/page.php, so the variables of this template are not known completely.',
			],
			$this->analyse(),
		);
	}

	public function testAnArrayPassedByReferenceMayBeChangedByTheCallee(): void
	{
		$this->project->write('src/functions.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @param array<string, int> $data
 */
function enrich(array &$data): void
{
	$data['b'] = 2;
}

PHP);
		$this->project->write('src/Sheet.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Sheet
{

	public function byReference(): string
	{
		$data = ['a' => 1];
		enrich($data);

		return (new Latte\Engine())->renderToString(__DIR__ . '/changed.latte', $data);
	}

	public function byValue(): string
	{
		$data = ['a' => 1];

		error_log((string) count($data));

		return (new Latte\Engine())->renderToString(__DIR__ . '/kept.latte', $data);
	}

}

PHP);
		$this->project->write('src/changed.latte', "{\$a}\n{\$b}\n");
		$this->project->write('src/kept.latte', "{\$a->x}\n{\$b}\n");

		self::assertSame(
			[
				'changed.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be defined. | Its renderer Sheet passes template variables in an array it does not spell out in Sheet::byReference(), so the variables of this template are not known completely.',
				'changed.latte:2 orisai.nette.latte.possiblyUndefinedVariable Variable $b might not be defined. | Its renderer Sheet passes template variables in an array it does not spell out in Sheet::byReference(), so the variables of this template are not known completely.',
				'kept.latte:1 property.nonObject Cannot access property $x on int.',
				'kept.latte:2 variable.undefined Undefined variable: $b',
			],
			$this->analyse(),
		);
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
