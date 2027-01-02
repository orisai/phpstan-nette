<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Nette\Application\UI\Component;
use Nette\Application\UI\Control;
use OriPhpstan\Nette\Link\ApplicationVersion;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\Destination\DestinationValues;
use OriPhpstan\Nette\Link\LinkJudge;
use OriPhpstan\Nette\Link\LinkReadings;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Link\Rule\LinkCallRule;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\LinkTargets;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\AbstractPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ContainerReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\CurrentActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\DelegatingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named\StartPage;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named\TargetPage;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\OutsideReadPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Presentation\Admin\Detail\DetailPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ProbeControl;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\PropertyReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ReadingControl;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\TargetPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Unmapped\LostPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\WidgetPresenter;
use function sprintf;
use function str_replace;

/**
 * @extends RuleTestCase<LinkCallRule>
 */
final class LinkCallRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/Fixtures';

	private const UNDECLARED = 'A read by an object the target does not pass itself to (a component\'s getPresenter(), a '
		. 'template\'s $presenter, an event handler) or by a subclass is not seen. Nette passes the parameter in the URL: '
		. 'declare it as a parameter of the method, a persistent property or a #[Parameter] property, or read it with '
		. 'getParameter(); or turn the report off with orisai.nette.link.reportUndefinedParameters: false.';

	private const POSSIBLY = 'Not every destination, linking class or container the link may have reads it so.';

	private const SHOW = TargetPresenter::class . '::actionShow()';

	private const DYNAMIC = DestinationValues::TIP;

	private const INNER = "Link destination 'inner:deep' names a signal of subcomponent 'inner': the link is not checked.";

	private const INNER_TIP = "Make the link through the subcomponent, \$this['inner']->link('deep!'), to check it.";

	private const ABSOLUTE = "State the destination absolutely (':Module:Presenter:action') to check it.";

	private const UNPARSED = 'The request then names an action or a presenter that does not exist; pass the parameters as '
		. 'arguments.';

	private const LOSSLESS = 'nette/application converts a value only without loss: \'5\' to int, not \'05\' or \'1.5\'.';

	private string $loader = self::FIXTURES . '/container-loader.php';

	private bool $reportUndefinedParameters = true;

	private bool $checkExplicitMixed = false;

	private bool $checkImplicitMixed = false;

	protected function getRule(): Rule
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);

		return new LinkCallRule(
			TestGuard::of(self::getContainer()),
			new LinkReadings(new LinkJudge(
				new DestinationGrammar(ApplicationVersion::get()),
				new LinkTargets(),
				new ArgumentJudge(
					$reflectionProvider,
					ApplicationVersion::convertsEnums(),
					$this->checkExplicitMixed,
					$this->checkImplicitMixed,
				),
				$reflectionProvider,
				$this->reportUndefinedParameters,
				new ParameterReads(
					self::getContainer()->getService('orisai.trace.sharedRichParser'),
					$reflectionProvider,
				),
			), new PresenterMappings($this->loader, new PresenterNamesFactory($reflectionProvider))),
			self::getContainer()->getService('orisai.nette.link.destinations'),
			ApplicationVersion::atLeast('3.2.0'),
		);
	}

	public function testPresenterLinks(): void
	{
		$target = TargetPresenter::class;
		$show = self::SHOW;
		$missing = $this->missingClass('MissingPresenter');
		$expected = [
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 17],
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 18],
			["Link destination 'Target:show' passes 2 positional arguments, but $show takes 1.", 19],
			["Link destination 'Target:show' passes parameter 'extra', which $show does not declare and no known code reads.", 20, self::UNDECLARED],
			["Link destination 'Missing:show' names presenter 'Missing', but class $missing does not exist.", 21],
			[
				sprintf(
					"Link destination 'Abstract:' names presenter 'Abstract', but class %s is abstract.",
					AbstractPresenter::class,
				),
				22,
			],
			[sprintf(
				"Link destination 'Widget:' names presenter 'Widget', but class %s is no presenter.",
				WidgetPresenter::class,
			), 23],
			[
				sprintf(
					"Link destination 'nope!' names signal 'nope', but %s has no public method handleNope().",
					SourcePresenter::class,
				),
				24,
			],
			[
				sprintf(
					"Link destination 'click!' passes no value for \$n, which %s::handleClick() requires.",
					SourcePresenter::class,
				),
				26,
			],
			["Link destination 'Target:list' passes 1 positional argument, but $target::renderList() takes 0.", 27],
			[
				"Link destination 'Target:nowhere' passes positional arguments, "
				. "but $target has neither actionNowhere() nor renderNowhere() to take them.",
				28,
			],
			["Link destination 'Target:nowhere' passes parameter 'x', which $target does not declare and no known code reads.", 29, self::UNDECLARED],
			[
				'The destination of link() is not a constant string: the link is not checked.',
				31,
				self::DYNAMIC,
			],
			["Link destination ':probe:x!' names a component with an empty name.", 32],
		];
		if (ApplicationVersion::atLeast('3.2.0')) {
			$expected[] = ["Link destination '@nope' names alias 'nope', which the presenter factory does not define.", 33];
		}

		$expected = [
			...$expected,
			["Link destination 'Missing:show' names presenter 'Missing', but class $missing does not exist.", 37, self::POSSIBLY],
			[
				"Link destination 'Target:optional': parameter \$page of $target::actionOptional() "
				. 'expects int, string given, which nette/application does not convert.',
				40,
			],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 43],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 44],
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 47],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 52],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 57],
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 62],
			[
				"Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application may not convert.",
				70,
				self::LOSSLESS,
			],
			[
				"Link destination 'Target:show': parameter \$id of $show expects int, float given, which nette/application may not convert.",
				72,
				self::LOSSLESS,
			],
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 74],
		];

		$this->analyse([self::FIXTURES . '/SourcePresenter.php'], $expected);
	}

	public function testControlLinks(): void
	{
		$control = ProbeControl::class;
		$this->analyse([self::FIXTURES . '/ProbeControl.php'], [
			[
				"Link destination ':Target:show' names a presenter, but a component other than a presenter links only signals.",
				16,
				"$control links its own signals; link a presenter with \$this->getPresenter()->link() or {plink}.",
			],
			[
				"Link destination 'toggle': parameter \$id of $control::handleToggle() expects int, string given, "
				. 'which nette/application does not convert.',
				20,
			],
			["Link destination 'nope' names signal 'nope', but $control has no public method handleNope().", 21],
			[self::INNER, 22, self::INNER_TIP],
			["Link destination 'this' passes positional arguments, which 'this!' does not take.", 23],
			[
				"Link destination 'toggle' passes parameter 'other', which $control::handleToggle() does not declare and no known "
				. 'code reads.',
				24,
				self::UNDECLARED,
			],
		]);
	}

	public function testLinkGeneratorLinks(): void
	{
		$show = self::SHOW;
		$this->analyse([self::FIXTURES . '/LinkGeneratorLinks.php'], [
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 13],
			[
				ApplicationVersion::atLeast('3.2.0')
					? "Link destination 'show' names no presenter: LinkGenerator needs 'Presenter:action'."
					: "Link destination 'show' is not valid for LinkGenerator, which takes 'Presenter:action' with an optional fragment.",
				14,
			],
			["Link destination 'Target:show' passes 2 positional arguments, but $show takes 1.", 15],
		]);
	}

	public function testRelativeLinksResolveInTheModule(): void
	{
		$users = $this->missingClass('AdminModule\UsersPresenter');
		$target = $this->missingClass('AdminModule\TargetPresenter');
		$this->analyse([self::FIXTURES . '/AdminModule/DashPresenter.php'], [
			["Link destination 'Users:' names presenter 'Admin:Users', but class $users does not exist.", 12],
			["Link destination 'Target:show' names presenter 'Admin:Target', but class $target does not exist.", 13],
		]);
	}

	public function testAnAbstractPresenterLinksOnlyAbsolutely(): void
	{
		$show = self::SHOW;
		$open = self::openTip(AbstractPresenter::class);
		$this->analyse([self::FIXTURES . '/AbstractPresenter.php'], [
			[self::linkingClassOpaque('nope!', AbstractPresenter::class), 12, $open],
			[
				self::linkingClassOpaque('Target:show', AbstractPresenter::class),
				13,
				'• ' . $open . "\n• " . self::ABSOLUTE,
			],
			["Link destination ':Target:show' passes no value for \$id, which $show requires.", 14],
		]);
	}

	public function testWhatCannotBeJudgedIsReported(): void
	{
		$this->analyse([self::FIXTURES . '/UnjudgedPresenter.php'], [
			[
				"Link destination 'grid:sort!' names a signal of subcomponent 'grid': the link is not checked.",
				18,
				"Make the link through the subcomponent, \$this['grid']->link('sort!'), to check it.",
			],
			[
				"Link destination 'grid-sort!' names a signal of subcomponent 'grid': the link is not checked.",
				19,
				"Make the link through the subcomponent, \$this['grid']->link('sort!'), to check it.",
			],
			['The destination of link() is not a constant string: the link is not checked.', 20, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 21, self::DYNAMIC],
			[self::linkingClassOpaque('save!', Control::class), 22, self::openTip(Control::class)],
			[
				"Link destination ':Target:show' names a presenter, but a component other than a presenter links only signals.",
				23,
				'• ' . self::POSSIBLY . "\n• " . Control::class
					. ' links its own signals; link a presenter with $this->getPresenter()->link() or {plink}.',
			],
			[
				self::linkingClassOpaque('Target:show', Component::class),
				24,
				'• ' . self::openTip(Component::class) . "\n• " . self::ABSOLUTE,
			],
		]);
	}

	public function testARelativeLinkOfAPresenterTheMappingNamesNotIsReported(): void
	{
		$this->analyse([self::FIXTURES . '/Unmapped/LostPresenter.php'], [
			[
				"Link destination 'Target:show' is relative to the module of " . LostPresenter::class
					. ', to which no presenter mapping gives a name: the link is not checked.',
				12,
				'No presenter factory maps the class to a presenter name, so Nette does not create it: map the class, '
					. 'name it by a PresenterNaming service, or '
					. "state the destination absolutely (':Module:Presenter:action').",
			],
		]);
	}

	/** A double star is the default mapping of nette/application 3.3. */
	public function testARelativeLinkOfAPresenterMappedByADoubleStarIsJudged(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '>=3.2.3');
		$this->loader = self::FIXTURES . '/double-star-container-loader.php';
		$show = DetailPresenter::class . '::actionShow()';
		$missing = str_replace('\Detail', '\Missing', DetailPresenter::class);
		$this->analyse([self::FIXTURES . '/Presentation/Home/HomePresenter.php'], [
			["Link destination 'Admin:Detail:show' passes no value for \$id, which $show requires.", 13],
			["Link destination 'Admin:Missing:show' names presenter 'Admin:Missing', but class $missing does not exist.", 14],
		]);
	}

	public function testTheProjectsPresenterFactoryDecidesWhetherAClassIsADestination(): void
	{
		$this->loader = self::FIXTURES . '/class-naming-container-loader.php';
		$target = TargetPage::class;
		$missing = str_replace('\Target', '\Missing', $target);
		$broken = str_replace('\Target', '\Broken', $target);
		$this->analyse([self::FIXTURES . '/Named/StartPage.php'], [
			["Link destination 'Target:show' passes no value for \$id, which $target::actionShow() requires.", 13],
			["Link destination 'Missing:show' names presenter 'Missing', but class $missing does not exist.", 14],
			["Link destination ':$target:show' passes no value for \$id, which $target::actionShow() requires.", 15],
			["Link destination ':Broken:show' names presenter 'Broken', but class $broken does not exist.", 17],
		]);
	}

	public function testAClassIsNoDestinationOfNettesPresenterFactory(): void
	{
		$target = TargetPage::class;
		$this->analyse([self::FIXTURES . '/Named/ClassDestinationPresenter.php'], [
			["Link destination ':$target:show' names presenter '$target', which is not a valid presenter name.", 12],
		]);
	}

	public function testAPresenterFactoryFailingForAnotherReasonLeavesTheLinkUnjudged(): void
	{
		$this->loader = self::FIXTURES . '/listed-container-loader.php';
		$target = TargetPage::class;
		$relative = 'is relative to the module of ' . StartPage::class
			. ', to which no presenter mapping gives a name: the link is not checked.';
		$tip = 'No presenter factory maps the class to a presenter name, so Nette does not create it: map the class, '
			. 'name it by a PresenterNaming service, or '
			. "state the destination absolutely (':Module:Presenter:action').";
		$this->analyse([self::FIXTURES . '/Named/StartPage.php'], [
			["Link destination 'Target:show' $relative", 12, $tip],
			["Link destination 'Target:show' $relative", 13, $tip],
			["Link destination 'Missing:show' $relative", 14, $tip],
			["Link destination ':$target:show' names presenter '$target', which is not a valid presenter name.", 15],
			["Link destination ':$target:show' names presenter '$target', which is not a valid presenter name.", 16],
			[
				"Link destination ':Broken:show' names presenter 'Broken', whose class the presenter factory fails to give: the link is not checked.",
				17,
				'The presenter factory of the container threw: The list is not loaded.',
			],
		]);
	}

	public function testParametersOfTheCurrentActionAndReadsOfTheQueryAreKnown(): void
	{
		$current = CurrentActionPresenter::class;
		$this->analyse(
			[self::FIXTURES . '/CurrentActionPresenter.php', self::FIXTURES . '/QueryReadingPresenter.php'],
			[
				[
					"Link destination 'this' passes parameter 'unknown', which $current does not declare and no known code reads.",
					15,
					self::UNDECLARED,
				],
				[
					"Link destination 'default' passes parameter 'unknown', "
					. "which $current::actionDefault() does not declare and no known code reads.",
					19,
					self::UNDECLARED,
				],
			],
		);
	}

	public function testNamedCallArguments(): void
	{
		$show = self::SHOW;
		$this->analyse([self::FIXTURES . '/NamedArgumentsPresenter.php'], [
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 12],
			["Link destination 'Target:show': parameter \$id of $show expects int, string given, which nette/application does not convert.", 13],
		]);
	}

	public function testUndefinedParametersMayBeAllowed(): void
	{
		$this->reportUndefinedParameters = false;
		$this->analyse([self::FIXTURES . '/ProbeControl.php'], [
			[
				"Link destination ':Target:show' names a presenter, but a component other than a presenter links only signals.",
				16,
				ProbeControl::class . ' links its own signals; link a presenter with $this->getPresenter()->link() or {plink}.',
			],
			[
				sprintf(
					"Link destination 'toggle': parameter \$id of %s::handleToggle() expects int, string given, "
					. 'which nette/application does not convert.',
					ProbeControl::class,
				),
				20,
			],
			[sprintf(
				"Link destination 'nope' names signal 'nope', but %s has no public method handleNope().",
				ProbeControl::class,
			), 21],
			[self::INNER, 22, self::INNER_TIP],
			["Link destination 'this' passes positional arguments, which 'this!' does not take.", 23],
		]);
	}

	public function testAParameterTheTargetReadsIsDeclared(): void
	{
		$this->analyse([self::FIXTURES . '/ReadsSourcePresenter.php'], [
			[
				sprintf(
					"Link destination 'Reading:show' passes parameter 'other', which %s::actionShow() does not declare and no known code reads.",
					ReadingPresenter::class,
				),
				12,
				self::UNDECLARED,
			],
			[
				sprintf(
					"Link destination 'Target:show': parameter \$id of %s expects int, int|string given, which nette/application may not convert.",
					self::SHOW,
				),
				27,
				self::LOSSLESS,
			],
		]);
	}

	public function testTheReadsOfTheRequestAreTheReceiversThatMayHoldItItsPropertyAndLoadState(): void
	{
		$target = ContainerReadingPresenter::class . '::actionShow()';
		$this->analyse([self::FIXTURES . '/ReceiverReadsSourcePresenter.php'], [
			[
				"Link destination 'ContainerReading:show' passes parameter 'debugMode', which $target does not declare and no known "
				. 'code reads.',
				12,
				self::UNDECLARED,
			],
			[
				"Link destination 'ContainerReading:show' passes parameter 'other', which $target does not declare and no known code reads.",
				12,
				self::UNDECLARED,
			],
			[
				sprintf(
					"Link destination 'PropertyReading:show' passes parameter 'other', which %s::actionShow() does not declare and no known "
						. 'code reads.',
					PropertyReadingPresenter::class,
				),
				14,
				self::UNDECLARED,
			],
		]);
	}

	public function testThePresenterOfAWildcardIsJudged(): void
	{
		$missing = $this->missingClass('MissingPresenter');
		$this->analyse([self::FIXTURES . '/WildcardPresenter.php'], [
			["Link destination 'Missing:*' names presenter 'Missing', but class $missing does not exist.", 12],
			[
				sprintf(
					"Link destination 'Widget:*' names presenter 'Widget', but class %s is no presenter.",
					WidgetPresenter::class,
				),
				15,
			],
		]);
	}

	public function testURLPartsOfADestinationForwardAndIsLinkCurrentDoNotParseAreReported(): void
	{
		$show = self::SHOW;
		$type = "Link destination 'Target:show': parameter \$id of $show expects int, string given, "
			. 'which nette/application does not convert.';
		$this->analyse([self::FIXTURES . '/UnparsedPresenter.php'], ApplicationVersion::atLeast('3.2.0') ? [
			[self::unparsed('Target:show?id=1', 'forward'), 12, self::UNPARSED],
			[self::unparsed('Target:show#top', 'isLinkCurrent'), 17, self::UNPARSED],
			[self::unparsed('//Target:show', 'isLinkCurrent'), 18, self::UNPARSED],
			[$type, 24, self::POSSIBLY],
			[self::unparsed('Target:show#top', 'forward'), 24, '• ' . self::POSSIBLY . "\n• " . self::UNPARSED],
		] : [
			[str_replace("'Target:show'", "'Target:show#top'", $type), 24],
			[$type, 24],
		]);
	}

	private static function unparsed(string $destination, string $method): string
	{
		return "Link destination '$destination' holds a '//', a query or a fragment, which $method() does not parse on "
			. 'nette/application 3.2 and newer: Nette reads them as a part of the presenter or the action name.';
	}

	public function testTheReadsOfTheClassesTheTargetPassesItselfToAreItsReads(): void
	{
		$this->analyse([self::FIXTURES . '/DelegatingSourcePresenter.php'], [
			[
				sprintf(
					"Link destination 'Delegating:show' passes parameter 'other', which %s::actionShow() does not declare and no known code reads.",
					DelegatingPresenter::class,
				),
				12,
				self::UNDECLARED,
			],
		]);
	}

	public function testAParameterCodeTheAnalysisDoesNotFollowReadsIsPossiblyUndefined(): void
	{
		$target = OutsideReadPresenter::class . '::actionShow()';
		$findings = [];
		foreach ($this->gatherAnalyserErrors([self::FIXTURES . '/OutsideReadSourcePresenter.php']) as $error) {
			$findings[] = [$error->getLine(), $error->getIdentifier(), $error->getMessage(), $error->getTip()];
		}

		$undefined = static fn (int $line, string $name): array => [
			$line,
			'orisai.nette.link.possiblyUndefinedParameter',
			"Link destination 'OutsideRead:show' passes parameter '$name', which $target does not declare and no known code"
				. ' reads.',
			self::UNDECLARED,
		];
		self::assertSame(
			[$undefined(13, 'byComponent'), $undefined(14, 'byHandler'), $undefined(15, 'byOverride')],
			$findings,
		);
	}

	public function testAComponentSignalReadsItsOwnParameters(): void
	{
		$this->analyse([self::FIXTURES . '/ReadingControl.php'], [
			[
				sprintf(
					"Link destination 'go' passes parameter 'other', which %s::handleGo() does not declare and no known code reads.",
					ReadingControl::class,
				),
				17,
				self::UNDECLARED,
			],
		]);
	}

	/**
	 * @return iterable<string, array{bool, bool, list<int>}>
	 */
	public static function provideMixedLevels(): iterable
	{
		yield 'level 8' => [false, false, [27]];
		yield 'level 9' => [true, false, [24, 26, 27]];
		yield 'level 10' => [true, true, [24, 25, 26, 27]];
	}

	/**
	 * @param list<int> $lines
	 *
	 * @dataProvider provideMixedLevels
	 */
	public function testMixedIsJudgedFromTheLevelsThatCheckIt(bool $explicit, bool $implicit, array $lines): void
	{
		$this->checkExplicitMixed = $explicit;
		$this->checkImplicitMixed = $implicit;
		$show = self::SHOW;
		$expected = [];
		foreach ($lines as $line) {
			$given = $line === 27 ? 'int|string' : 'mixed';
			$expected[] = [
				"Link destination 'Target:show': parameter \$id of $show expects int, $given given, which nette/application may not convert.",
				$line,
				self::LOSSLESS,
			];
		}

		$this->analyse([self::FIXTURES . '/ReadsSourcePresenter.php'], [
			[
				sprintf(
					"Link destination 'Reading:show' passes parameter 'other', which %s::actionShow() does not declare and no known code reads.",
					ReadingPresenter::class,
				),
				12,
				self::UNDECLARED,
			],
			...$expected,
		]);
	}

	public function testUnknownMappingJudgesOnlyWhatNeedsNone(): void
	{
		$this->loader = self::FIXTURES . '/no-such-loader.php';
		$this->analyse([self::FIXTURES . '/AdminModule/DashPresenter.php'], []);
	}

	public function testEachContainerReadsTheLink(): void
	{
		$this->loader = self::FIXTURES . '/container-loader-two.php';
		$users = $this->missingClass('AdminModule\UsersPresenter');
		$target = $this->missingClass('AdminModule\TargetPresenter');
		$this->analyse([self::FIXTURES . '/AdminModule/DashPresenter.php'], [
			["Link destination 'Users:' names presenter 'Admin:Users', but class $users does not exist.", 12],
			["Link destination 'Users:' names presenter 'Users', but class $users does not exist.", 12],
			["Link destination 'Target:show' names presenter 'Admin:Target', but class $target does not exist.", 13],
			["Link destination 'Target:show' names presenter 'Target', but class $target does not exist.", 13],
			["Link destination ':Target:show' names presenter 'Target', but class $target does not exist.", 14, self::POSSIBLY],
		]);
	}

	private static function linkingClassOpaque(string $destination, string $class): string
	{
		return "Link destination '$destination' depends on the class of the object, and an object of $class may be of a "
			. 'subclass: the link is not checked.';
	}

	private static function openTip(string $class): string
	{
		return "The subclasses of $class are not all known in an open project: set projectType: closed in an application.";
	}

	private function missingClass(string $relative): string
	{
		return 'Tests\\OriPhpstan\\Nette\\Unit\\Link\\Fixtures\\' . $relative;
	}

	public function testDestinationsOfAFewConstantStrings(): void
	{
		$missing = sprintf(
			"Link destination 'Missing:%%s' names presenter 'Missing', but class %s does not exist.",
			$this->missingClass('MissingPresenter'),
		);
		$show = sprintf($missing, 'show');
		$this->analyse([self::FIXTURES . '/DestinationsPresenter.php', self::FIXTURES . '/DestinationsTrait.php'], [
			[sprintf($missing, 'own'), 16],
			[
				"Link destination 'Target:show' passes no value for \$id, which " . self::SHOW . ' requires.',
				23,
				self::POSSIBLY,
			],
			[$show, 24],
			[$show, 25, self::POSSIBLY],
			[$show, 26, self::POSSIBLY],
			[$show, 27, self::POSSIBLY],
			[$show, 28],
			[sprintf($missing, 'made'), 29],
			[$show, 30, self::POSSIBLY],
			[sprintf($missing, 'joined'), 31],
			[$show, 32, self::POSSIBLY],
			[sprintf($missing, 'own'), 33],
			[$show, 34],
			['The destination of link() is not a constant string: the link is not checked.', 35, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 36, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 37, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 38, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 39, self::DYNAMIC],
			[$show, 40, self::POSSIBLY],
			['The destination of link() is not a constant string: the link is not checked.', 41, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 42, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 43, self::DYNAMIC],
			['The destination of link() is not a constant string: the link is not checked.', 44, self::DYNAMIC],
			[$show, 51, self::POSSIBLY],
			[
				"Link destination 'Target:show' passes no value for \$id, which " . self::SHOW . ' requires.',
				51,
				self::POSSIBLY,
			],
			['The destination of link() is not a constant string: the link is not checked.', 53, self::DYNAMIC],
			[$show, 56],
			['The destination of link() is not a constant string: the link is not checked.', 57, self::DYNAMIC],
			[
				"Link destination 'Target:list' passes parameter 'id', which " . TargetPresenter::class
					. '::renderList() does not declare and no known code reads.',
				59,
				'• ' . self::POSSIBLY . "\n• " . self::UNDECLARED,
			],
		]);
	}

	public function testADestinationNotKnownOnEveryPathIsNotChecked(): void
	{
		$dynamic = 'The destination of link() is not a constant string: the link is not checked.';
		$missing = "Link destination 'Missing:show' names presenter 'Missing', but class "
			. $this->missingClass('MissingPresenter') . ' does not exist.';
		$errors = [[$missing, 18], [$missing, 19, self::POSSIBLY]];
		for ($line = 20; $line <= 33; $line++) {
			$errors[] = [$dynamic, $line, self::DYNAMIC];
		}

		$this->analyse([self::FIXTURES . '/UnknownDestinationsPresenter.php'], $errors);
		$this->analyse([self::FIXTURES . '/top-level-links.php'], [
			[$dynamic, 7, self::DYNAMIC],
			[$dynamic, 9, self::DYNAMIC],
		]);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testDestinationsOfAnEnumAndAMatch(): void
	{
		$missing = sprintf(
			"Link destination 'Missing:%%s' names presenter 'Missing', but class %s does not exist.",
			$this->missingClass('MissingPresenter'),
		);
		$this->analyse([self::FIXTURES . '/DestinationKindPresenter.php'], [
			[sprintf($missing, 'kind'), 13, self::POSSIBLY],
			[sprintf($missing, 'kind'), 14, self::POSSIBLY],
			[sprintf($missing, 'show'), 15, self::POSSIBLY],
			[sprintf($missing, 'kind'), 16, self::POSSIBLY],
		]);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../../Fixtures/Link/phpstan-test.neon'];
	}

}
