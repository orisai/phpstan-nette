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
use const PHP_VERSION_ID;

// A template a method receives in a parameter is what its callers pass. In a closed project, and for a private method
// in any, a method whose every call is written in the analysed files and made by a way into a renderer's code passing a
// template object the trace follows renders those objects only: a variable every caller assigns is defined, one some
// assign possibly undefined naming one that does not, one none assigns undefined. A method no call that may run reaches
// renders nothing: in a closed project its template is an orphan. The method stays open where a call is not written as
// one (a callable), passes what the trace does not follow, is made by a method its callers pass the template to (two
// hops), the parameter is written, variadic or by reference, the object comes through a constructor, and for a public
// method in an open project.
final class TemplateParameterSpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'property.onlyWritten',
	];

	private const SHAPES = [
		'Hop' => <<<'PHP'
final class Hop
{

	public function show(Template $t): void
	{
		$t->setFile(__DIR__ . '/hop.latte');
		$t->b = 1;
		$t->render();
	}

}

final class HopOne extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		$this->template->o = 1;
		(new Hop())->show($this->template);
	}

}

final class HopTwo extends Control
{

	public function render(): void
	{
		$this->template->o = 1;
		(new Hop())->show($this->template);
	}

}
PHP,
		'Nullable' => <<<'PHP'
final class Nullable
{

	public function showNullable(?Template $t): void
	{
		if ($t === null) {
			return;
		}

		$t->setFile(__DIR__ . '/nullable.latte');
		$t->render();
	}

}

final class NullableControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new Nullable())->showNullable($this->template);
	}

}
PHP,
		'StaticHop' => <<<'PHP'
final class StaticHop
{

	public static function showStatic(Template $t): void
	{
		$t->setFile(__DIR__ . '/static.latte');
		$t->render();
	}

}

final class StaticHopControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		StaticHop::showStatic($this->template);
	}

}
PHP,
		'Created' => <<<'PHP'
final class Created
{

	public function showCreated(Template $t): void
	{
		$t->setFile(__DIR__ . '/created.latte');
		$t->render();
	}

}

final class CreatedCaller
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function run(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		(new Created())->showCreated($t);
	}

}
PHP,
		'Nobody' => <<<'PHP'
final class Nobody
{

	public function showNobody(Template $t): void
	{
		$t->setFile(__DIR__ . '/nobody.latte');
		$t->a = 1;
		$t->render();
	}

}
PHP,
		'Private' => <<<'PHP'
final class PrivateControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		$this->showPrivate($this->template);
	}

	private function showPrivate(Template $t): void
	{
		$t->setFile(__DIR__ . '/private.latte');
		$t->render();
	}

}
PHP,
		'Closure' => <<<'PHP'
final class ClosureControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		$show = function (Template $t): void {
			$t->setFile(__DIR__ . '/closure.latte');
			$t->render();
		};
		$show($this->template);
		$arrow = fn (Nette\Bridges\ApplicationLatte\Template $t) => $t->renderToString(__DIR__ . '/arrow.latte');
		$arrow($this->template);
	}

}
PHP,
		'Callable' => <<<'PHP'
final class ByCallable
{

	public function showCallable(Template $t): void
	{
		$t->setFile(__DIR__ . '/callable.latte');
		$t->render();
	}

	public function showFirstClass(Template $t): void
	{
		$t->setFile(__DIR__ . '/first-class.latte');
		$t->render();
	}

}

final class ByCallableControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		call_user_func([new ByCallable(), 'showCallable'], $this->template);
		$show = Closure::fromCallable([new ByCallable(), 'showFirstClass']);
		$show($this->template);
	}

}
PHP,
		'Unread' => <<<'PHP'
interface TemplateSource
{

	public function template(): Template;

}

final class Unread
{

	public function showUnread(Template $t): void
	{
		$t->setFile(__DIR__ . '/unread.latte');
		$t->render();
	}

}

final class UnreadControl extends Control
{

	private TemplateSource $source;

	public function __construct(TemplateSource $source)
	{
		$this->source = $source;
	}

	public function render(): void
	{
		$this->template->a = 1;
		(new Unread())->showUnread($this->template);
		(new Unread())->showUnread($this->source->template());
	}

}
PHP,
		'TwoHops' => <<<'PHP'
final class Relay
{

	public function relay(Template $t): void
	{
		$t->r = 1;
		(new TwoHops())->showTwoHops($t);
	}

}

final class TwoHops
{

	public function showTwoHops(Template $t): void
	{
		$t->setFile(__DIR__ . '/two-hops.latte');
		$t->render();
	}

}

final class TwoHopsControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new Relay())->relay($this->template);
	}

}
PHP,
		'Written' => <<<'PHP'
final class Written
{

	private Template $fallback;

	private bool $flag;

	public function __construct(Template $fallback, bool $flag)
	{
		$this->fallback = $fallback;
		$this->flag = $flag;
	}

	public function showReassigned(Template $t): void
	{
		if ($this->flag) {
			$t = $this->fallback;
		}

		$t->setFile(__DIR__ . '/reassigned.latte');
		$t->render();
	}

	public function showVariadic(Template ...$templates): void
	{
		foreach ($templates as $t) {
			$t->setFile(__DIR__ . '/variadic.latte');
			$t->render();
		}
	}

	public function showByReference(Template &$t): void
	{
		$t->setFile(__DIR__ . '/by-reference.latte');
		$t->render();
	}

}

final class WrittenControl extends Control
{

	private Written $written;

	public function __construct(Written $written)
	{
		$this->written = $written;
	}

	public function render(): void
	{
		$this->template->a = 1;
		$template = $this->template;
		$this->written->showReassigned($template);
		$this->written->showVariadic($template);
		$this->written->showByReference($template);
	}

}
PHP,
		'Recursive' => <<<'PHP'
final class Recursive
{

	public function showRecursive(Template $t, int $depth): void
	{
		if ($depth > 0) {
			$this->showRecursive($t, $depth - 1);

			return;
		}

		$t->setFile(__DIR__ . '/recursive.latte');
		$t->render();
	}

}

final class RecursiveControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new Recursive())->showRecursive($this->template, 2);
	}

}
PHP,
		'Held' => <<<'PHP'
final class Held
{

	private Template $template;

	public function __construct(Template $template)
	{
		$this->template = $template;
	}

	public function showHeld(): void
	{
		$this->template->setFile(__DIR__ . '/held.latte');
		$this->template->render();
	}

}

final class HeldControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new Held($this->template))->showHeld();
	}

}
PHP,
	];

	private const PROMOTED = <<<'PHP'
final class Promoted
{

	public function __construct(private Template $template)
	{
	}

	public function showPromoted(): void
	{
		$this->template->setFile(__DIR__ . '/promoted.latte');
		$this->template->render();
	}

}

final class PromotedControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new Promoted($this->template))->showPromoted();
		$show = (new FirstClass())->showFirstClassSyntax(...);
		$show($this->template);
	}

}

final class FirstClass
{

	public function showFirstClassSyntax(Template $t): void
	{
		$t->setFile(__DIR__ . '/first-class-syntax.latte');
		$t->render();
	}

}
PHP;

	private const TEMPLATES = [
		'hop' => '{$a}{$o}{$b}{$z}',
		'nullable' => '{$a}{$z}',
		'static' => '{$a}{$z}',
		'created' => '{$a}{$z}',
		'nobody' => '{$a}{$z}',
		'private' => '{$a}{$z}',
		'closure' => '{$a}{$z}',
		'arrow' => '{$a}{$z}',
		'callable' => '{$a}{$z}',
		'first-class' => '{$a}{$z}',
		'unread' => '{$a}{$z}',
		'two-hops' => '{$a}{$r}{$z}',
		'reassigned' => '{$a}{$z}',
		'variadic' => '{$a}{$z}',
		'by-reference' => '{$a}{$z}',
		'recursive' => '{$a}{$z}',
		'held' => '{$a}{$z}',
	];

	private const PROMOTED_TEMPLATES = [
		'promoted' => '{$a}{$z}',
		'first-class-syntax' => '{$a}{$z}',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-parameter');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testATemplateParameterIsWhatTheCallersPass(): void
	{
		foreach (self::SHAPES as $name => $code) {
			$this->project->write('src/' . $name . '.php', self::file($code));
		}

		$templates = self::TEMPLATES;
		if (PHP_VERSION_ID >= 80100) {
			$this->project->write('src/Promoted.php', self::file(self::PROMOTED));
			$templates += self::PROMOTED_TEMPLATES;
		}

		foreach ($templates as $name => $code) {
			$this->project->write('src/' . $name . '.latte', $code . "\n");
		}

		$open = [
			'arrow' => ['$z undefined'],
			'by-reference' => [self::possibly(
				'$a',
				'WrittenControl::render()',
				'Written::showByReference()',
			), '$z open'],
			'callable' => [self::possibly(
				'$a',
				'ByCallableControl::render()',
				'ByCallable::showCallable()',
			), '$z open'],
			'closure' => ['$z undefined'],
			'created' => [self::possibly('$a', 'CreatedCaller::run()', 'Created::showCreated()'), '$z open'],
			'first-class' => ['$a open', '$z open'],
			'first-class-syntax' => [
				self::possibly('$a', 'PromotedControl::render()', 'FirstClass::showFirstClassSyntax()'),
				'$z open',
			],
			'held' => [self::possibly('$a', 'HeldControl::render()', 'Held::showHeld()'), '$z open'],
			'hop' => [
				self::possibly('$a', 'HopOne::render()', 'Hop::show()'),
				self::possibly('$o', 'HopOne::render()', 'Hop::show()'),
				'$z open',
			],
			'nobody' => ['$z open'],
			'nullable' => [self::possibly('$a', 'NullableControl::render()', 'Nullable::showNullable()'), '$z open'],
			'private' => ['$z undefined'],
			'promoted' => [self::possibly('$a', 'PromotedControl::render()', 'Promoted::showPromoted()'), '$z open'],
			'reassigned' => [self::possibly('$a', 'WrittenControl::render()', 'Written::showReassigned()'), '$z open'],
			'recursive' => [self::possibly(
				'$a',
				'RecursiveControl::render()',
				'Recursive::showRecursive()',
			), '$z open'],
			'static' => [self::possibly('$a', 'StaticHopControl::render()', 'StaticHop::showStatic()'), '$z open'],
			'two-hops' => [
				self::possibly('$a', 'TwoHopsControl::render()', 'TwoHops::showTwoHops()'),
				self::possibly('$r', 'TwoHopsControl::render()', 'TwoHops::showTwoHops()'),
				'$z open',
			],
			'unread' => [self::possibly('$a', 'UnreadControl::render()', 'Unread::showUnread()'), '$z open'],
			// The trace runs no item of the variadic parameter, so nothing reaches the template (an orphan).
			'variadic' => ['$a undefined', '$z undefined', 'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.'],
		];
		// A method no call that may run enters renders nothing: Nobody::showNobody() has no call, CreatedCaller::run(), the
		// only caller of Created::showCreated(), has none either.
		$orphan = ['$a undefined', '$z undefined', 'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.'];
		$closed = [
			'created' => $orphan,
			'hop' => [self::possibly('$a', 'HopOne::render()', 'HopTwo::render()'), '$z undefined'],
			'nobody' => $orphan,
			'nullable' => ['$z undefined'],
			'static' => ['$z undefined'],
		] + $open;
		ksort($closed);
		if (PHP_VERSION_ID < 80100) {
			unset($open['promoted'], $open['first-class-syntax'], $closed['promoted'], $closed['first-class-syntax']);
		}

		self::assertSame(['closed' => $closed, 'open' => $open], [
			'closed' => $this->analyse('closed'),
			'open' => $this->analyse('open'),
		]);
	}

	private static function file(string $code): string
	{
		return "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Template;\n\n"
			. $code . "\n";
	}

	// Per template, each finding as the variable and how it is reported: undefined, possibly undefined with the
	// renderers its tip names, or open: possibly undefined as the variables of the template are not known completely.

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
			] + (PHP_VERSION_ID >= 80100 ? ['phpVersion' => 80100] : []),
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			// nette/application 3.1's template property is `Template|DefaultTemplate|stdClass`, which a caller passing it is told.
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
