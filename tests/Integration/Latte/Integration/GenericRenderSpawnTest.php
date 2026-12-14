<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function ksort;
use function preg_match;
use function sort;
use function sprintf;
use function str_replace;
use function strtolower;
use function substr;
use function ucfirst;
use const PHP_VERSION_ID;

// A method whose `@orisai-latte-generic-render $parameter` names a template parameter renders what its callers pass.
// Where the method stays a way to the template of its own (a public method of an open project), the template keeps
// its findings and each call passing a template object the trace follows reports the variables it does not assign; where
// every call of it is written, the renders of a chain of such methods join into their outermost callers' renders. A
// method without the annotation, and a hop without it, keep the one-hop bound.
final class GenericRenderSpawnTest extends BaseTestCase
{

	// nette/application 3.1's template property is `Template|stdClass`, which a call passing or calling it is told.
	private const UNRELATED_IDENTIFIERS = [
		'argument.type',
		'method.nonObject',
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'property.onlyWritten',
	];

	private const GENERIC = '/** @orisai-latte-generic-render $t */';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('generic-render');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAGenericRenderIsCheckedAtItsCallers(): void
	{
		foreach (['Plain' => false, 'Generic' => true] as $prefix => $generic) {
			$this->write($prefix . 'Hop', self::hop($prefix, $generic));
			$this->write($prefix . 'Relay', self::relay($prefix, $generic, false, 'relay'));
			$this->write($prefix . 'Middle', self::relay($prefix . 'Middle', false, $generic, 'middle'));
			$this->write($prefix . 'Private', self::privateHop($prefix, $generic));
			$this->write($prefix . 'PrivateRelay', self::privateRelay($prefix, $generic));
		}

		$open = [
			'GenericHop.php' => [
				self::atCaller(24, '$z', 'generic-hop', 'GenericHop::show()', 'GenericHopA::render()'),
				self::atCaller(34, '$a', 'generic-hop', 'GenericHop::show()', 'GenericHopB::render()'),
				self::atCaller(34, '$z', 'generic-hop', 'GenericHop::show()', 'GenericHopB::render()'),
				'48 orisai.nette.latte.callerPossiblyUndefinedVariable Variable $a might not be defined when this call renders'
					. ' src/generic-hop.latte. | GenericHopC::render() assigns it only conditionally.',
				self::atCaller(48, '$z', 'generic-hop', 'GenericHop::show()', 'GenericHopC::render()'),
			],
			'GenericRelay.php' => [
				self::atCaller(35, '$z', 'generic-relay', 'GenericRelayShow::show()', 'GenericRelayA::render()'),
				self::atCaller(45, '$a', 'generic-relay', 'GenericRelayShow::show()', 'GenericRelayB::render()'),
				self::atCaller(45, '$z', 'generic-relay', 'GenericRelayShow::show()', 'GenericRelayB::render()'),
			],
		];
		foreach (['generic', 'plain'] as $kind) {
			$prefix = ucfirst($kind);
			$open += [
				$kind . '-hop' => [self::possibly(
					'$a',
					$prefix . 'HopA::render()',
					$prefix . 'Hop::show()',
				), '$z open'],
				$kind . '-middle' => [
					self::possibly('$a', $prefix . 'MiddleRelayA::render()', $prefix . 'MiddleRelayB::render()'),
					'$z open',
				],
				$kind . '-private' => [
					self::possibly('$a', $prefix . 'Private::render()', $prefix . 'Private::renderOther()'),
					'$z undefined',
				],
				$kind . '-private-relay' => [
					self::possibly('$a', $prefix . 'PrivateRelay::render()', $prefix . 'PrivateRelay::renderOther()'),
					'$z undefined',
				],
				$kind . '-relay' => [
					self::possibly('$a', $prefix . 'RelayA::render()', $prefix . 'RelayB::render()'),
					'$z open',
				],
			];
		}

		$closed = [
			'generic-hop' => [self::possibly('$a', 'GenericHopA::render()', 'GenericHopB::render()'), '$z undefined'],
			'generic-relay' => [
				self::possibly('$a', 'GenericRelayA::render()', 'GenericRelayB::render()'),
				'$z undefined',
			],
			'plain-hop' => [self::possibly('$a', 'PlainHopA::render()', 'PlainHopB::render()'), '$z undefined'],
		] + $open;
		unset($closed['GenericHop.php'], $closed['GenericRelay.php']);
		ksort($open);
		ksort($closed);

		self::assertSame(
			['closed' => $closed, 'open' => $open],
			['closed' => $this->analyse('closed'), 'open' => $this->analyse('open')],
		);
	}

	public function testTheAnnotationNamesATemplateItRendersOrPassesOn(): void
	{
		$this->write('Annotated', <<<'PHP'
final class Annotated
{

	/**
	 * @orisai-latte-generic-render $t
	 * @orisai-latte-generic-render $u
	 */
	public function both(Template $t, ?Template $u): void
	{
		$t->setFile(__DIR__ . '/both.latte');
		$t->render();
		(new Other())->take($u);
	}

	/** @orisai-latte-generic-render */
	public function nameless(Template $t): void
	{
		$t->setFile(__DIR__ . '/both.latte');
		$t->render();
	}

	/** @orisai-latte-generic-render $missing */
	public function missing(Template $t): void
	{
		$t->setFile(__DIR__ . '/both.latte');
		$t->render();
	}

	/** @orisai-latte-generic-render $text */
	public function notTemplate(string $text): void
	{
		echo $text;
	}

	/** @orisai-latte-generic-render $t */
	public function unused(Template $t): void
	{
		$t->a = 1;
	}

}

final class Other
{

	public function take(?Template $t): void
	{
	}

}
PHP);
		$expected = [
			'Annotated.php' => [
				'21 orisai.nette.latte.genericRender @orisai-latte-generic-render of Annotated::nameless() names no'
					. ' parameter.',
				self::invalid(28, 'Annotated::missing()', '$missing, which it does not declare.'),
				self::invalid(35, 'Annotated::notTemplate()', '$text of type string, which is not a Latte template.'),
				self::invalid(41, 'Annotated::unused()', '$t, which it neither renders nor passes on.'),
			],
		];
		if (PHP_VERSION_ID >= 80000) {
			$this->write('Promoted', <<<'PHP'
final class Promoted
{

	/** @orisai-latte-generic-render $t */
	public function __construct(private Template $t)
	{
	}

	public function show(): void
	{
		$this->t->setFile(__DIR__ . '/both.latte');
		$this->t->render();
	}

}
PHP);
			$expected['Promoted.php'] = [
				self::invalid(10, 'Promoted::__construct()', '$t, which it neither renders nor passes on.')
					. ' | A promoted parameter is kept in a property: the methods rendering it receive no template from their'
					. ' callers.',
			];
		}

		$this->project->write('src/both.latte', "{\$a}\n");
		$findings = [];
		foreach ($this->analyse('open') as $file => $summaries) {
			if (substr($file, -4) === '.php') {
				$findings[$file] = $summaries;
			}
		}

		ksort($expected);
		self::assertSame($expected, $findings);
	}

	private function write(string $name, string $code): void
	{
		$this->project->write(
			'src/' . $name . '.php',
			"<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Template;\n\n"
				. $code . "\n",
		);
	}

	private static function hop(string $prefix, bool $generic): string
	{
		$doc = $generic ? self::GENERIC : '';
		$template = strtolower($prefix) . '-hop';

		return <<<PHP
final class {$prefix}Hop
{

	{$doc}
	public function show(Template \$t): void
	{
		\$t->setFile(__DIR__ . '/{$template}.latte');
		\$t->render();
	}

}

final class {$prefix}HopA extends Control
{

	public function render(): void
	{
		\$this->template->a = 1;
		(new {$prefix}Hop())->show(\$this->template);
	}

}

final class {$prefix}HopB extends Control
{

	public function render(): void
	{
		(new {$prefix}Hop())->show(\$this->template);
	}

}

final class {$prefix}HopC extends Control
{

	public function render(bool \$flag): void
	{
		if (\$flag) {
			\$this->template->a = 1;
		}

		(new {$prefix}Hop())->show(\$this->template);
	}

}
PHP;
	}

	private static function relay(string $prefix, bool $genericRelay, bool $genericShow, string $kind): string
	{
		$relayDoc = $genericRelay ? self::GENERIC : '';
		$showDoc = $genericShow ? self::GENERIC : '';
		$template = strtolower(str_replace('Middle', '', $prefix)) . '-' . $kind;

		return <<<PHP
final class {$prefix}Relay
{

	{$relayDoc}
	public function relay(Template \$t): void
	{
		(new {$prefix}RelayShow())->show(\$t);
	}

}

final class {$prefix}RelayShow
{

	{$showDoc}
	public function show(Template \$t): void
	{
		\$t->setFile(__DIR__ . '/{$template}.latte');
		\$t->render();
	}

}

final class {$prefix}RelayA extends Control
{

	public function render(): void
	{
		\$this->template->a = 1;
		(new {$prefix}Relay())->relay(\$this->template);
	}

}

final class {$prefix}RelayB extends Control
{

	public function render(): void
	{
		(new {$prefix}Relay())->relay(\$this->template);
	}

}
PHP;
	}

	private static function privateHop(string $prefix, bool $generic): string
	{
		$doc = $generic ? self::GENERIC : '';
		$template = strtolower($prefix) . '-private';

		return <<<PHP
final class {$prefix}Private extends Control
{

	public function render(): void
	{
		\$this->template->a = 1;
		\$this->show(\$this->template);
	}

	public function renderOther(): void
	{
		\$this->show(\$this->template);
	}

	{$doc}
	private function show(Template \$t): void
	{
		\$t->setFile(__DIR__ . '/{$template}.latte');
		\$t->render();
	}

}
PHP;
	}

	private static function privateRelay(string $prefix, bool $generic): string
	{
		$doc = $generic ? self::GENERIC : '';
		$template = strtolower($prefix) . '-private-relay';

		return <<<PHP
final class {$prefix}PrivateRelay extends Control
{

	public function render(): void
	{
		\$this->template->a = 1;
		\$this->relay(\$this->template);
	}

	public function renderOther(): void
	{
		\$this->relay(\$this->template);
	}

	{$doc}
	private function relay(Template \$t): void
	{
		\$this->show(\$t);
	}

	private function show(Template \$t): void
	{
		\$t->setFile(__DIR__ . '/{$template}.latte');
		\$t->render();
	}

}
PHP;
	}

	/**
	 * @return array<string, list<string>>
	 */
	private function analyse(string $projectType): array
	{
		foreach (['generic', 'plain'] as $kind) {
			foreach (['hop', 'relay', 'middle', 'private', 'private-relay'] as $template) {
				$this->project->write('src/' . $kind . '-' . $template . '.latte', "{\$a}{\$z}\n");
			}
		}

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
			if (in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)) {
				continue;
			}

			$file = str_replace([$this->project->path('src') . '/', '.latte'], '', $message['file']);
			$summary = self::summary((string) $message['identifier'], $message['message']);
			if (preg_match(
				'~^orisai\.nette\.latte\.(?:caller|genericRender)~',
				(string) $message['identifier'],
			) === 1) {
				$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
				$summary = $message['line'] . ' ' . $summary . ($tip === null ? '' : ' | ' . $tip);
			}

			$findings[$file][] = $summary;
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

	private static function atCaller(
		int $line,
		string $variable,
		string $template,
		string $method,
		string $caller
	): string
	{
		return sprintf(
			'%d orisai.nette.latte.callerUndefinedVariable Variable %s is not defined when this call renders src/%s.latte.'
				. ' | %s renders the template with what its callers assign, and %s does not assign it.',
			$line,
			$variable,
			$template,
			$method,
			$caller,
		);
	}

	private static function invalid(int $line, string $method, string $rest): string
	{
		return $line . ' orisai.nette.latte.genericRender @orisai-latte-generic-render of ' . $method . ' names ' . $rest;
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
			: $match[1] . ' possibly: ' . ucfirst($match[2]);
	}

}
