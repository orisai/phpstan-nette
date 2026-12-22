<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_keys;
use function array_map;
use function dirname;
use function lcfirst;
use function sort;
use function str_replace;
use function strpos;

/**
 * An object reaching code the analysis does not read other than as an argument of its own: inside an array or another
 * object, through a callable PHP's functions call, or unpacked. Both tiers.
 */
final class ComponentAddsIndirectHandSpawnTest extends BaseTestCase
{

	private const SHEET = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue()';

	private const COMPONENT = 'final class IndirectUser extends Nette\\Application\\UI\\Control';

	private const UNRESOLVED = 'a call the analysis cannot resolve';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-indirect');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnObjectHeldByAHandedValueOrPassedByPhpsFunctionsIsHanded(): void
	{
		$cases = [
			'ArrayLiteral' => ['(new VendorSheet())->setValue([$presenter]);', self::SHEET],
			'ArrayNested' => ['(new VendorSheet())->setValue([\'a\' => [$presenter]]);', self::SHEET],
			'ArrayVariable' => ['$list = [$presenter]; (new VendorSheet())->setValue($list);', self::SHEET],
			'ArrayAppend' => ['$list = []; $list[] = $presenter; (new VendorSheet())->setValue($list);', self::SHEET],
			'ArraySpreadItself' => ['$list = [$presenter]; $list = [...$list, 1]; $callback(...$list);', self::UNRESOLVED],
			'ArrayPush' => ['$list = []; array_push($list, $presenter); (new VendorSheet())->setValue($list);', self::SHEET],
			'ArrayPlus' => ['$list = []; $list += [$presenter]; (new VendorSheet())->setValue($list);', self::SHEET],
			'ArrayReference' => ['$list = []; $list[] = &$presenter; (new VendorSheet())->setValue($list);', self::SHEET],
			'Boxed' => ['$box = new stdClass(); $box->held = $presenter; (new VendorSheet())->setValue($box);', self::SHEET],
			'CallUserFunc' => ['call_user_func([new VendorSheet(), \'setValue\'], $presenter);', self::SHEET],
			'CallUserFuncFirstClass' => ['call_user_func((new VendorSheet())->setValue(...), $presenter);', self::SHEET],
			'CallUserFuncString' => [
				'call_user_func(\'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue\', $presenter);',
				self::SHEET,
			],
			'CallUserFuncClassConstant' => ['call_user_func([VendorSheet::class, \'setValue\'], $presenter);', self::SHEET],
			'CallUserFuncStaticFirstClass' => ['call_user_func(VendorSheet::setValue(...), $presenter);', self::SHEET],
			'CallUserFuncUnpacked' => ['call_user_func($callback, ...[$presenter]);', self::UNRESOLVED],
			'ArrayMapVariable' => ['$list = [$presenter]; array_map($callback, $list);', self::UNRESOLVED],
			'CallUserFuncCallable' => ['call_user_func($callback, $presenter);', self::UNRESOLVED],
			'CallUserFuncArray' => ['call_user_func_array($callback, [$presenter]);', self::UNRESOLVED],
			'CallUserFuncArrayVariable' => ['$args = [$presenter]; call_user_func_array($callback, $args);', self::UNRESOLVED],
			'Unpacked' => ['$args = [$presenter]; $callback(...$args);', self::UNRESOLVED],
			'ArrayMap' => ['array_map($callback, [$presenter]);', self::UNRESOLVED],
			'ArrayMapSecond' => ['array_map($callback, [1], [$presenter]);', self::UNRESOLVED],
			'ArrayMapNull' => ['array_map(null, [1], [$presenter]);', null],
			'ArrayWalkExtra' => ['$rows = [1]; array_walk($rows, $callback, $presenter);', self::UNRESOLVED],
			'ArrayOfData' => ['(new VendorSheet())->setValue([$presenter->getName(), 1]);', null],
			'ArrayOfUnrelated' => ['$list = []; $list[] = new DateTime(); (new VendorSheet())->setValue($list);', null],
			'ArrayToNette' => ['$presenter->getTemplate()->setParameters([\'p\' => $presenter]);', null],
			'CallUserFuncData' => ['call_user_func([new VendorSheet(), \'setValue\'], $presenter->getName());', null],
			'CallUserFuncInternal' => ['call_user_func(\'spl_object_id\', $presenter);', null],
			'CallUserFuncClosure' => ['call_user_func(static function ($p): void {}, $presenter);', null],
		];
		$this->assertJudged($cases, 'final class IndirectUser');
	}

	/**
	 * In a component, where a value the syntax cannot follow may be any container, data passed in arrays opens nothing.
	 */
	public function testDataPassedInArraysByAComponentOpensNothing(): void
	{
		$many = '$data = [];';
		for ($i = 0; $i < 20; $i++) {
			$many .= " \$data['c$i'] = \$this->dates()[0]->format('$i') . \$i; \$data['d$i'] = \$this->names[$i];";
		}

		$cases = [
			'MapReturned' => ['array_map($callback, $this->dates());', null],
			'MapFiltered' => ['$dates = array_filter($this->dates()); array_map($callback, $dates);', null],
			'MapDocumented' => ['array_map($callback, $names);', null],
			'MapGetter' => ['array_map($callback, (new Nette\Application\UI\Form())->getHttpData());', null],
			'CallLocal' => ['$args = [$names[0], $this->dates()]; call_user_func_array($callback, $args);', null],
			'CallReturned' => ['call_user_func_array($callback, $this->dates());', null],
			'SpreadLocal' => ['$args = [$names[0], 1]; $callback(...$args);', null],
			'SpreadReturned' => ['$callback(...$this->dates());', null],
			'SpreadMixed' => ['$callback(...$this->mixed());', null],
			'SpreadProperty' => ['$callback(...$this->names);', null],
			'OtherParameter' => ['new IndirectFiller($this, [$presenter]);', null],
			'ManyWrites' => ["$many (new VendorSheet())->setValue(\$data);", null],
			'WrittenInLoop' => [
				'$items = []; foreach ($this->dates() as $k => $date) { $items[$k] = [$date->format(\'j\'), $date]; }'
					. ' (new VendorSheet())->setValue($items);',
				null,
			],
		];
		$this->assertJudged($cases, self::COMPONENT);
	}

	/**
	 * @dataProvider provideUnknownItems
	 */
	public function testItemsAComponentCannotTellMayBeAContainer(string $code, string $within = ''): void
	{
		$this->assertJudged(['Unknown' => [$code, self::UNRESOLVED]], self::COMPONENT, $within);
	}

	/**
	 * @return iterable<string, array{0: string, 1?: string}>
	 */
	public static function provideUnknownItems(): iterable
	{
		yield 'an array a callee fills' => ['$list = []; $this->fill($list, $presenter); $callback(...$list);'];
		yield 'an array a callee fills, by a function' => [
			'$list = []; $this->fill($list, $presenter); call_user_func_array($callback, $list);',
		];

		yield 'an undocumented array' => ['array_map($callback, $undocumented);'];
		yield 'an undocumented array assigned again' => [
			'if ($names === []) { $undocumented = []; } array_map($callback, $undocumented);',
		];

		yield 'an array documented as one only' => ['array_map($callback, $vague);'];
		yield 'an undocumented return' => ['array_map($callback, $this->undocumented());'];
		yield 'an undocumented property' => ['array_map($callback, $this->undocumented);'];
		yield 'a cast' => ['$list = (array) $undocumented; array_map($callback, $list);'];
		yield 'an undocumented array captured' => [
			'(static function () use ($callback, $undocumented): void { $callback(...$undocumented); })();',
			'a closure in ',
		];
	}

	/**
	 * @param array<string, array{string, string|null}> $cases by name, the body and what it hands the presenter to
	 */
	private function assertJudged(array $cases, string $declaration, string $within = ''): void
	{
		$methods = '';
		foreach ($cases as $name => [$code]) {
			$methods .= "\n\t/**\n\t * @param list<string> \$names\n\t * @param array \$vague\n\t */\n\tpublic function " . lcfirst(
				$name,
			) . "(callable \$callback, {$name}Presenter \$presenter, array \$names, array \$undocumented, array \$vague): void"
				. "\n\t{\n\t\t$code\n\t}\n";
			$this->project->write('src/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

final class {$name}Presenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['outside']->getName();
	}

}

PHP);
		}

		$this->project->writeCalls('src/calls.php', ['IndirectUser' => array_map('lcfirst', array_keys($cases))]);
		$this->project->write('src/IndirectFiller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class IndirectFiller
{

	public function __construct($container, array $others)
	{
		$container['outside'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/IndirectUser.php', <<<PHP
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

$declaration
{

	/** @var list<string> */
	public array \$names = [];

	public array \$undocumented = [];
$methods
	/** @return list<DateTime> */
	private function dates(): array
	{
		return [];
	}

	/** @return list<mixed> */
	private function mixed(): array
	{
		return [];
	}

	private function undocumented(): array
	{
		return [];
	}

	private function fill(array &\$list, object \$value): void
	{
		\$list[] = \$value;
	}

}

PHP);

		$expected = [];
		$presenters = [];
		foreach ($cases as $name => [, $target]) {
			$presenters[] = $this->project->path('src/' . $name . 'Presenter.php');
			$expected[] = $target === null
				? "{$name}Presenter.php:8 Component 'outside' does not exist on {$name}Presenter. | No path holds it"
					. " here, and {$name}Presenter declares no createComponentOutside()."
				: "{$name}Presenter.php:8 Component 'outside' may not exist on {$name}Presenter. | The container may"
					. ' hold children the analysis does not name: ' . $within . 'IndirectUser::' . lcfirst(
						$name,
					) . "() hands it to $target,"
					. " which the analysis does not read. Check isset(\$container['outside']) before reading it.";
		}

		sort($expected);
		foreach ([[], $presenters] as $only) {
			self::assertSame($expected, $this->findings($only), $only === [] ? 'typed' : 'syntactic');
		}
	}

	/**
	 * @param list<string> $only
	 * @return list<string>
	 */
	private function findings(array $only): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => 'closed',
			],
			['src'],
			[],
			$only,
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		sort($findings);

		return $findings;
	}

}
