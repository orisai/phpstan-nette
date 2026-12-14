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

/**
 * A renderer's public method without a lifecycle: always an entry in an open project, in a closed one only where a call
 * may enter it, counted as dead-code-detector counts calls.
 */
final class UncalledEntrySpawnTest extends BaseTestCase
{

	private const LIVE = <<<'PHP'
final class LiveControl extends Control
{

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/live.latte');
	}

}
PHP;

	private const ORPHAN = 'orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.';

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

	private const API = <<<'PHP'
/**
 * @api
 */
final class ApiClass
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function showApiClass(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiClass.latte');
		$t->render();
	}

}

final class ApiMethod
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	/**
	 * @api
	 */
	public function showApiMethod(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiMethod.latte');
		$t->render();
	}

}

interface ApiShows
{

	/**
	 * @api
	 */
	public function showApiInterface(): void;

}

final class ApiInterface implements ApiShows
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function showApiInterface(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiInterface.latte');
		$t->render();
	}

}

/**
 * @api
 */
interface ApiShowsAll
{

	public function showApiInterfaceClass(): void;

}

final class ApiInterfaceClass implements ApiShowsAll
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function showApiInterfaceClass(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiInterfaceClass.latte');
		$t->render();
	}

}

abstract class ApiParentBase
{

	/**
	 * @api
	 */
	public function showApiParent(): void
	{
	}

}

final class ApiParent extends ApiParentBase
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function showApiParent(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiParent.latte');
		$t->render();
	}

}

final class ApiOther
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	/**
	 * @api
	 */
	public function other(): void
	{
	}

	public function showApiOther(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/showApiOther.latte');
		$t->render();
	}

}

final class ApiTemplate
{

	/**
	 * @api
	 */
	public function showApiTemplate(Template $t): void
	{
		$t->setFile(__DIR__ . '/api-template.latte');
		$t->render();
	}

}

final class ApiTemplateControl extends Control
{

	public function render(): void
	{
		$this->template->a = 1;
		(new ApiTemplate())->showApiTemplate($this->template);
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

		$caller = [self::ORPHAN];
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
			'showNever' => [self::orphan('Never::showNever()')],
			'showUnrelated' => [self::orphan('Unrelated::showUnrelated()')],
		] + $open;
		ksort($closed);

		self::assertSame(['closed' => $closed, 'open' => $open], [
			'closed' => $this->analyse('closed'),
			'open' => $this->analyse('open'),
		]);
	}

	public function testAnApiMethodIsAWayInInBothProjectTypes(): void
	{
		$this->project->write('src/Api.php', self::file(self::API));
		foreach (['showApiClass', 'showApiMethod', 'showApiInterface', 'showApiInterfaceClass', 'showApiParent', 'showApiOther'] as $method) {
			$this->project->write('src/' . $method . '.latte', "{\$a}{\$z}\n");
		}

		$this->project->write('src/api-template.latte', "{\$a}{\$z}\n");

		$open = [
			'api-template' => [self::possibly(
				'$a',
				'ApiTemplateControl::render()',
				'ApiTemplate::showApiTemplate()',
			), '$z open'],
			'showApiClass' => ['$z undefined'],
			'showApiInterface' => ['$z undefined'],
			'showApiInterfaceClass' => ['$z undefined'],
			'showApiMethod' => ['$z undefined'],
			'showApiOther' => ['$z undefined'],
			'showApiParent' => ['$z undefined'],
		];
		$closed = [
			'showApiOther' => [self::orphan('ApiOther::showApiOther()')],
		] + $open;
		ksort($closed);

		self::assertSame(['closed' => $closed, 'open' => $open], [
			'closed' => $this->analyse('closed'),
			'open' => $this->analyse('open'),
		]);
	}

	// A receiver PHPStan types from PHPDoc: an unrelated class is no call, the class, an ancestor or an interface is one,
	// and a type the receiver may hold an object of no known class in is a possible call.
	public function testAPhpDocReceiverTypeCounts(): void
	{
		$cases = [
			'ParamUnrelated' => "/** @param Lookalike \$x */\nfunction callParamUnrelated(object \$x): void\n{\n\t\$x->showParamUnrelated();\n}",
			'ParamOwn' => "/** @param ParamOwn \$x */\nfunction callParamOwn(object \$x): void\n{\n\t\$x->showParamOwn();\n}",
			'VarUnrelated' => "function callVarUnrelated(): void\n{\n\t/** @var Lookalike \$x */\n\t\$x = make();\n\t\$x->showVarUnrelated();\n}",
			'VarInterface' => "function callVarInterface(): void\n{\n\t/** @var ShowsVar \$x */\n\t\$x = make();\n\t\$x->showVarInterface();\n}",
			'ReturnUnrelated' => "function callReturnUnrelated(Factory \$f): void\n{\n\t\$f->lookalike()->showReturnUnrelated();\n}",
			'ReturnAncestor' => "function callReturnAncestor(Factory \$f): void\n{\n\t\$f->base()->showReturnAncestor();\n}",
			'PropertyUnrelated' => "function callPropertyUnrelated(Factory \$f): void\n{\n\t\$f->look->showPropertyUnrelated();\n}",
			'Mixed' => "/** @param mixed \$x */\nfunction callMixed(\$x): void\n{\n\t\$x->showMixed();\n}",
			'Template' => "/**\n * @template T\n * @param T \$x\n */\nfunction callTemplate(\$x): void\n{\n\t\$x->showTemplate();\n}",
			'UnionUnknown' => "/** @param Lookalike|object \$x */\nfunction callUnionUnknown(object \$x): void\n{\n\t\$x->showUnionUnknown();\n}",
		];
		$code = self::file(<<<'PHP'
final class Lookalike
{

	public function showParamUnrelated(): void
	{
	}

	public function showVarUnrelated(): void
	{
	}

	public function showReturnUnrelated(): void
	{
	}

	public function showPropertyUnrelated(): void
	{
	}

	public function showUnionUnknown(): void
	{
	}

}

interface ShowsVar
{

	public function showVarInterface(): void;

}

abstract class AncestorBase
{

	abstract public function showReturnAncestor(): void;

}

/**
 * @property Lookalike $look
 */
final class Factory
{

	/** @return Lookalike */
	public function lookalike(): object
	{
		return new Lookalike();
	}

	/** @return AncestorBase */
	public function base(): object
	{
		throw new LogicException();
	}

	public function __get(string $name): object
	{
		return new Lookalike();
	}

}

function make(): object
{
	return new Lookalike();
}

PHP);
		foreach ($cases as $case => $caller) {
			$parent = ['VarInterface' => ' implements ShowsVar', 'ReturnAncestor' => ' extends AncestorBase'][$case] ?? '';
			$declaration = "final class $case";
			$renderer = str_replace("$declaration\n", "$declaration$parent\n", self::renderer($case, 'show' . $case));
			$code .= "\n" . $renderer . "\n\n" . $caller . "\n";
			$this->project->write('src/show' . $case . '.latte', "{\$a}{\$z}\n");
		}

		$this->project->write('src/PhpDoc.php', $code);
		$this->project->write('src/Live.php', self::file(self::LIVE));
		$this->project->write('src/live.latte', "<p></p>\n");

		$called = ['$z undefined'];
		self::assertSame(
			[
				'showMixed' => $called,
				'showParamOwn' => $called,
				'showParamUnrelated' => [self::orphan('ParamUnrelated::showParamUnrelated()')],
				'showPropertyUnrelated' => [self::orphan('PropertyUnrelated::showPropertyUnrelated()')],
				'showReturnAncestor' => $called,
				'showReturnUnrelated' => [self::orphan('ReturnUnrelated::showReturnUnrelated()')],
				'showTemplate' => $called,
				'showUnionUnknown' => $called,
				'showVarInterface' => $called,
				'showVarUnrelated' => [self::orphan('VarUnrelated::showVarUnrelated()')],
			],
			$this->analyse('closed'),
		);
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
			$summary = self::summary((string) $message['identifier'], $message['message']);
			$tip = $message['identifier'] === 'orisai.nette.latte.orphanTemplate'
				? $this->project->tipOf($message['file'], $message['line'], $message['message'])
				: null;
			$findings[$file][] = $tip === null ? $summary : $summary . ' | ' . $tip;
		}

		ksort($findings);
		foreach ($findings as $file => $summaries) {
			sort($summaries);
			$findings[$file] = $summaries;
		}

		return $findings;
	}

	private static function orphan(string $uncalled): string
	{
		return self::ORPHAN . ' | It is rendered only by ' . $uncalled . ', which no call that may run enters.';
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
