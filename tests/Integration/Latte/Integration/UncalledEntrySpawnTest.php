<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function ksort;
use function preg_match;
use function sort;
use function str_replace;
use function substr;

// A public method a renderer has no lifecycle for is a way in of its own in an open project, where outside code may
// call it. In a closed project it is one only where a call may enter it, as shipmonk/dead-code-detector counts calls: a
// call on the class, on a receiver of no known class, on an interface the class implements, a string naming it, a
// template calling it; a call on an unrelated final class is no call of it, and a method no call enters renders nothing,
// so its template is an orphan. A same-named call on an unrelated final class is no caller of a template parameter
// either, so the template is the join over the callers that are; a call on a receiver of no known class keeps it open.
final class UncalledEntrySpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'property.onlyWritten',
	];

	private const RENDERERS = [
		'Direct' => 'showDirect',
		'Mixed' => 'showMixed',
		'Implementing' => 'showImplementing',
		'Unrelated' => 'showUnrelated',
		'Named' => 'showNamed',
		'Templated' => 'showTemplated',
		'Never' => 'showNever',
	];

	private const CALLERS = <<<'PHP'
interface Shows
{

	public function showImplementing(): void;

}

final class Lookalike
{

	public function showUnrelated(): void
	{
	}

	public function showJoinedTyped(int $x): void
	{
	}

}

function callDirect(Direct $direct): void
{
	$direct->showDirect();
}

function callMixed($mixed): void
{
	$mixed->showMixed();
}

function callImplementing(Shows $shows): void
{
	$shows->showImplementing();
}

function callUnrelated(Lookalike $lookalike): void
{
	$lookalike->showUnrelated();
	$lookalike->showJoinedTyped(1);
}

function callNamed(Named $named): void
{
	call_user_func([$named, 'showNamed']);
}

function callJoinedMixed($mixed): void
{
	$mixed->showJoinedMixed(1);
}
PHP;

	private const JOINED = <<<'PHP'
final class JoinedTyped
{

	public function showJoinedTyped(Template $t): void
	{
		$t->setFile(__DIR__ . '/joined-typed.latte');
		$t->render();
	}

}

final class JoinedMixed
{

	public function showJoinedMixed(Template $t): void
	{
		$t->setFile(__DIR__ . '/joined-mixed.latte');
		$t->render();
	}

}

final class JoinedControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new JoinedTyped())->showJoinedTyped($this->template);
		(new JoinedMixed())->showJoinedMixed($this->template);
	}

}
PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('uncalled-entry');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnUncalledMethodIsAWayInOnlyInAnOpenProject(): void
	{
		foreach (self::RENDERERS as $class => $method) {
			$this->project->write('src/' . $class . '.php', self::file(self::renderer($class, $method)));
			$this->project->write('src/' . $method . '.latte', "{\$a}{\$z}\n");
		}

		$this->project->write('src/callers.php', self::file(self::CALLERS));
		$this->project->write('src/Joined.php', self::file(self::JOINED));
		$this->project->write('src/caller.latte', "{\$templated->showTemplated()}\n");
		$this->project->write('src/joined-typed.latte', "{\$a}{\$z}\n");
		$this->project->write('src/joined-mixed.latte', "{\$a}{\$z}\n");

		$orphan = [
			'$a undefined',
			'$z undefined',
			'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.',
		];
		$caller = [
			'$templated undefined',
			'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.',
		];
		$open = [
			'caller' => $caller,
			'joined-mixed' => [self::possibly(
				'$a',
				'JoinedControl::render()',
				'JoinedMixed::showJoinedMixed()',
			), '$z open'],
			'joined-typed' => [self::possibly(
				'$a',
				'JoinedControl::render()',
				'JoinedTyped::showJoinedTyped()',
			), '$z open'],
			'showDirect' => ['$z undefined'],
			'showImplementing' => ['$z undefined'],
			'showMixed' => ['$z undefined'],
			'showNamed' => ['$z undefined'],
			'showNever' => ['$z undefined'],
			'showTemplated' => ['$z undefined'],
			'showUnrelated' => ['$z undefined'],
		];
		$closed = [
			'joined-typed' => ['$z undefined'],
			'showNever' => $orphan,
			'showUnrelated' => $orphan,
		] + $open;
		ksort($closed);

		self::assertSame(['closed' => $closed, 'open' => $open], [
			'closed' => $this->analyse('closed'),
			'open' => $this->analyse('open'),
		]);
	}

	private static function renderer(string $class, string $method): string
	{
		$implements = $class === 'Implementing' ? ' implements Shows' : '';

		return <<<PHP
final class $class$implements
{

	private Nette\Application\UI\TemplateFactory \$templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory \$templateFactory)
	{
		\$this->templateFactory = \$templateFactory;
	}

	public function $method(): void
	{
		\$t = \$this->templateFactory->createTemplate();
		\$t->a = 1;
		\$t->setFile(__DIR__ . '/$method.latte');
		\$t->render();
	}

}
PHP;
	}

	private static function file(string $code): string
	{
		return "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Template;\n\n"
			. $code . "\n";
	}

	/**
	 * @return array<string, list<string>>
	 */
	private function analyse(string $projectType): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => $projectType,
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (
				in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)
				|| substr($message['file'], -6) !== '.latte'
			) {
				continue;
			}

			$file = str_replace([$this->project->path('src') . '/', '.latte'], '', $message['file']);
			$findings[$file][] = self::summary((string) $message['identifier'], $message['message']);
		}

		ksort($findings);
		foreach ($findings as $file => $summaries) {
			sort($summaries);
			$findings[$file] = $summaries;
		}

		return $findings;
	}

	private static function possibly(string $variable, string $assigning, string $notAssigning): string
	{
		return $variable . ' possibly: ' . $assigning . ' assigns, ' . $notAssigning . ' does not';
	}

	private static function summary(string $identifier, string $message): string
	{
		if (preg_match('~^Undefined variable: (\$\w+)$~', $message, $match) === 1) {
			return $match[1] . ' undefined';
		}

		if (preg_match('~^Variable (\$\w+) might not be defined\. \| (.*)$~s', $message, $match) !== 1) {
			return $identifier . ' ' . $message;
		}

		if (preg_match('~not known completely~', $match[2]) === 1) {
			return $match[1] . ' open';
		}

		return preg_match(
			'~It is assigned when (\S+) renders this template, but not when (\S+) does~',
			$match[2],
			$when,
		) === 1
			? $match[1] . ' possibly: ' . $when[1] . ' assigns, ' . $when[2] . ' does not'
			: $match[1] . ' possibly: ' . $match[2];
	}

}
