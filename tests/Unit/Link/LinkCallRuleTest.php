<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use OriPhpstan\Nette\Link\ApplicationVersion;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\LinkJudge;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Link\Rule\LinkCallRule;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\LinkTargets;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\AbstractPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ProbeControl;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\TargetPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\WidgetPresenter;
use function sprintf;

/**
 * @extends RuleTestCase<LinkCallRule>
 */
final class LinkCallRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/Fixtures';

	private const UNDECLARED = 'Nette passes it in the URL; declare it as a parameter of the method, a persistent property '
		. 'or a #[Parameter] property, or turn the report off with orisai.nette.link.reportUndefinedParameters: false.';

	private const POSSIBLY = 'Not every destination, linking class or container the link may have reads it so.';

	private const SHOW = TargetPresenter::class . '::actionShow()';

	private const LOSSLESS = 'nette/application converts a value only without loss: \'5\' to int, not \'05\' or \'1.5\'.';

	private string $loader = self::FIXTURES . '/container-loader.php';

	private bool $reportUndefinedParameters = true;

	protected function getRule(): Rule
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);

		return new LinkCallRule(
			TestGuard::of(self::getContainer()),
			new LinkJudge(
				new DestinationGrammar(ApplicationVersion::get()),
				new LinkTargets(),
				new ArgumentJudge($reflectionProvider, ApplicationVersion::atLeast('3.3.0')),
				$reflectionProvider,
				$this->reportUndefinedParameters,
			),
			new PresenterMappings($this->loader),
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
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 18],
			["Link destination 'Target:show' passes 2 positional arguments, but $show takes 1.", 19],
			["Link destination 'Target:show' passes parameter 'extra', which $show does not declare.", 20, self::UNDECLARED],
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
			["Link destination 'Target:nowhere' passes parameter 'x', which $target does not declare.", 29, self::UNDECLARED],
			[
				'The destination of link() is not a constant string: the link is not checked.',
				31,
				'A destination passed in or read from a structure is not followed yet.',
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
				"Link destination 'Target:optional' passes string to \$page of $target::actionOptional(), "
				. 'which nette/application does not convert to int.',
				40,
			],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 43],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 44],
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 47],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 52],
			["Link destination 'Target:show' passes no value for \$id, which $show requires.", 57],
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 62],
			[
				"Link destination 'Target:show' passes string to \$id of $show, which nette/application may not convert to int.",
				70,
				self::LOSSLESS,
			],
			[
				"Link destination 'Target:show' passes float to \$id of $show, which nette/application may not convert to int.",
				72,
				self::LOSSLESS,
			],
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 74],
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
				"Link destination 'toggle' passes string to \$id of $control::handleToggle(), which nette/application does not convert to int.",
				20,
			],
			["Link destination 'nope' names signal 'nope', but $control has no public method handleNope().", 21],
			["Link destination 'this' passes positional arguments, which 'this!' does not take.", 23],
			["Link destination 'toggle' passes parameter 'other', which $control::handleToggle() does not declare.", 24, self::UNDECLARED],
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
		$this->analyse([self::FIXTURES . '/AbstractPresenter.php'], [
			["Link destination ':Target:show' passes no value for \$id, which $show requires.", 14],
		]);
	}

	public function testNamedCallArguments(): void
	{
		$show = self::SHOW;
		$this->analyse([self::FIXTURES . '/NamedArgumentsPresenter.php'], [
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 12],
			["Link destination 'Target:show' passes string to \$id of $show, which nette/application does not convert to int.", 13],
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
					"Link destination 'toggle' passes string to \$id of %s::handleToggle(), which nette/application does not convert to int.",
					ProbeControl::class,
				),
				20,
			],
			[sprintf(
				"Link destination 'nope' names signal 'nope', but %s has no public method handleNope().",
				ProbeControl::class,
			), 21],
			["Link destination 'this' passes positional arguments, which 'this!' does not take.", 23],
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

	private function missingClass(string $relative): string
	{
		return 'Tests\\OriPhpstan\\Nette\\Unit\\Link\\Fixtures\\' . $relative;
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../../Fixtures/Link/phpstan-test.neon'];
	}

}
