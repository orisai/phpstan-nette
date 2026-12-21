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
			'ArrayWalkExtra' => ['$rows = [1]; array_walk($rows, $callback, $presenter);', self::UNRESOLVED],
			'ArrayOfData' => ['(new VendorSheet())->setValue([$presenter->getName(), 1]);', null],
			'ArrayOfUnrelated' => ['$list = []; $list[] = new DateTime(); (new VendorSheet())->setValue($list);', null],
			'ArrayToNette' => ['$presenter->getTemplate()->setParameters([\'p\' => $presenter]);', null],
			'CallUserFuncData' => ['call_user_func([new VendorSheet(), \'setValue\'], $presenter->getName());', null],
			'CallUserFuncInternal' => ['call_user_func(\'spl_object_id\', $presenter);', null],
			'CallUserFuncClosure' => ['call_user_func(static function ($p): void {}, $presenter);', null],
		];
		$methods = '';
		foreach ($cases as $name => [$code]) {
			$methods .= "\n\tpublic function " . lcfirst(
				$name,
			) . "(callable \$callback, {$name}Presenter \$presenter): void"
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

final class IndirectUser
{
$methods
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
					. ' hold children the analysis does not name: IndirectUser::' . lcfirst(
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
