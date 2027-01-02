<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteLink;

use OriPhpstan\Nette\Link\ApplicationVersion;
use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;
use function ucfirst;

/**
 * The links of a template are judged per class rendering it: `{link}` and `n:href` against the control, `{plink}`
 * against the presenter.
 */
final class TemplateLinksTest extends LatteInvalidationMatrixCase
{

	/** PHPStan's own report of a closed project on the harness's control. */
	private const DYNAMIC = 'widget.latte:7 :: orisai.nette.link.dynamicDestination :: The destination of a template link '
		. 'is not a constant string: the link is not checked.';

	private const UNUSED_TYPE = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never'
		. ' returns null so it can be removed from the return type.';

	public function testTheLinksOfASharedTemplateAreJudgedPerRenderer(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-links',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::widgetSource('ScratchWidgetB', self::handleSource()),
					),
					'expect' => [
						self::UNUSED_TYPE,
						"widget.latte:2 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
							. 'but ScratchWidgetA has no public method handleNope().',
						"widget.latte:2 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
							. 'but ScratchWidgetB has no public method handleNope().',
						"widget.latte:3 :: orisai.nette.link.argumentType :: Link destination 'toggle!': parameter \$id of "
							. 'ScratchWidgetA::handleToggle() expects int, string given, which nette/application does not convert.',
						"widget.latte:3 :: orisai.nette.link.argumentType :: Link destination 'toggle!': parameter \$id of "
							. 'ScratchWidgetB::handleToggle() expects int, string given, which nette/application does not convert.',
						self::unknownPresenter(4, 'nope!'),
						'widget.latte:5 :: orisai.nette.link.presenterNotFound :: Link destination \':Missing:\' names presenter '
							. "'Missing', but class ScratchMissingPresenter does not exist.",
						self::unknownPresenter(6, 'Missing:'),
						self::DYNAMIC,
					],
					'reanalysed' => ['ScratchWidgetB.php', 'widget.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedWidgets($scenario),
			[
				self::UNUSED_TYPE,
				"widget.latte:1 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'toggle!' names signal "
					. "'toggle', but ScratchWidgetB has no public method handleToggle().",
				"widget.latte:2 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
					. 'but ScratchWidgetA has no public method handleNope().',
				"widget.latte:2 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
					. 'but ScratchWidgetB has no public method handleNope().',
				"widget.latte:3 :: orisai.nette.link.possiblyArgumentType :: Link destination 'toggle!': parameter \$id of "
					. 'ScratchWidgetA::handleToggle() expects int, string given, which nette/application does not convert.',
				"widget.latte:3 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'toggle!' names signal "
					. "'toggle', but ScratchWidgetB has no public method handleToggle().",
				self::unknownPresenter(4, 'nope!'),
				'widget.latte:5 :: orisai.nette.link.presenterNotFound :: Link destination \':Missing:\' names presenter '
					. "'Missing', but class ScratchMissingPresenter does not exist.",
				self::unknownPresenter(6, 'Missing:'),
				self::DYNAMIC,
			],
		);
	}

	public function testAPresenterLinkIsJudgedAgainstThePresenters(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-presenter-links',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTargetPresenter.php',
						self::targetSource('int $id, int $page'),
					),
					'expect' => [self::UNUSED_TYPE, ...self::presenterErrors(true)],
					'reanalysed' => ['ScratchTargetPresenter.php', 'page.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedPresenters($scenario),
			[self::UNUSED_TYPE, ...self::presenterErrors(false)],
		);
	}

	public function testAPresenterLinkOfAControlIsMadeByItsPresenterNotByTheControl(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-control-presenter-links',
			[],
			static function (InvalidationScenario $scenario): void {
				self::seedLoader($scenario);
				$scenario->write('ScratchTargetPresenter.php', self::targetSource('int $id'));
				$scenario->write('ScratchPanelTemplate.php', self::panelTemplateSource());
				$scenario->write(
					'ScratchPanel.php',
					self::renderingControlSource('ScratchPanel', 'panel.latte', 'ScratchPanelTemplate'),
				);
				$scenario->write('panel.latte', <<<'LATTE'
{templateType ScratchPanelTemplate}
<a href="{plink :Target:show 5}">target</a>
<a href="{plink :Missing:}">missing</a>
<a href="{plink nope!}">relative</a>
<a href="{link nope!}">own</a>

LATTE);
				$scenario->write('ScratchBasePresenter.php', self::basePresenterSource());
				$scenario->write('ScratchHomePresenter.php', self::presenterSource('ScratchHomePresenter', ''));
				$scenario->write('ScratchShared.php', self::renderingControlSource(
					'ScratchShared',
					'page.latte',
					'Nette\Bridges\ApplicationLatte\DefaultTemplate',
				));
				$scenario->write('page.latte', <<<'LATTE'
<a href="{plink :Missing:}">missing</a>
<a href="{plink nope!}">relative</a>

LATTE);
				$scenario->write('orphan.latte', <<<'LATTE'
<a href="{plink nope!}">relative</a>
<a href="{plink :Missing:}">missing</a>
<a href="{link nope!}">own</a>
<a href="{link this}">this</a>

LATTE);
			},
			[
				self::UNUSED_TYPE,
				'ScratchPanelTemplate.php:6 :: shipmonk.deadProperty.neverRead :: Property ScratchPanelTemplate::$presenter is '
					. 'never read',
				'ScratchPanelTemplate.php:6 :: shipmonk.deadProperty.neverWritten :: Property '
					. 'ScratchPanelTemplate::$presenter is never written',
				'orphan.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path reaches '
					. 'this template file.',
				"orphan.latte:1 :: orisai.nette.link.presenterOpaque :: Link destination 'nope!' depends on the presenter "
					. 'rendering the template, which is not known: the link is not checked.',
				"orphan.latte:2 :: orisai.nette.link.presenterNotFound :: Link destination ':Missing:' names presenter "
					. "'Missing', but class ScratchMissingPresenter does not exist.",
				"orphan.latte:3 :: orisai.nette.link.linkingClassOpaque :: Link destination 'nope!' is made by the control "
					. 'rendering the template, which is not known: the link is not checked.',
				"page.latte:1 :: orisai.nette.link.presenterNotFound :: Link destination ':Missing:' names presenter "
					. "'Missing', but class ScratchMissingPresenter does not exist.",
				"page.latte:2 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'nope!' names signal 'nope', "
					. 'but ScratchHomePresenter has no public method handleNope().',
				"page.latte:2 :: orisai.nette.link.presenterOpaque :: Link destination 'nope!' depends on the presenter "
					. 'rendering the template, which is not known: the link is not checked.',
				"panel.latte:3 :: orisai.nette.link.presenterNotFound :: Link destination ':Missing:' names presenter "
					. "'Missing', but class ScratchMissingPresenter does not exist.",
				"panel.latte:4 :: orisai.nette.link.presenterOpaque :: Link destination 'nope!' depends on the presenter "
					. 'rendering the template, which is not known: the link is not checked.',
				"panel.latte:5 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', but "
					. 'ScratchPanel has no public method handleNope().',
			],
		);
	}

	public function testADestinationAMethodGivesIsJudgedAsWhatItReturns(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-given-links',
			[],
			static function (InvalidationScenario $scenario): void {
				self::seedLoader($scenario);
				$scenario->write('ScratchPanel.php', str_replace(
					"\tpublic function render()",
					"\tpublic function destination(): string\n\t{\n\t\treturn 'nope!';\n\t}\n\n\tpublic function render()",
					self::renderingControlSource('ScratchPanel', 'panel.latte', 'ScratchPanelTemplate'),
				));
				$scenario->write('panel.latte', <<<'LATTE'
{templateType ScratchPanelTemplate}
<a href="{link $control->destination()}">method</a>
<a href="{link $typed}">typed</a>
{var $local = $control->destination()}
<a href="{link $local}">local</a>

LATTE);
				$scenario->write('ScratchPanelTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchPanelTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public ScratchPanel $control;

	/** @var 'nope!'|'gone!' */
	public string $typed;

}

PHP);
			},
			[
				self::UNUSED_TYPE,
				self::deadProperty(6, 'control', 'neverRead', 'read'),
				self::deadProperty(6, 'control', 'neverWritten', 'written'),
				self::deadProperty(9, 'typed', 'neverRead', 'read'),
				self::deadProperty(9, 'typed', 'neverWritten', 'written'),
				self::panelSignalNotFound(2, 'nope'),
				self::panelSignalNotFound(3, 'gone'),
				self::panelSignalNotFound(3, 'nope'),
				'panel.latte:5 :: orisai.nette.link.dynamicDestination :: The destination of a template link is not a constant '
					. 'string: the link is not checked.',
			],
		);
	}

	private static function deadProperty(int $line, string $property, string $identifier, string $use): string
	{
		return "ScratchPanelTemplate.php:$line :: shipmonk.deadProperty.$identifier :: Property "
			. "ScratchPanelTemplate::\$$property is never $use";
	}

	private static function panelSignalNotFound(int $line, string $signal): string
	{
		return "panel.latte:$line :: orisai.nette.link.signalNotFound :: Link destination '$signal!' names signal "
			. "'$signal', but ScratchPanel has no public method handle" . ucfirst($signal) . '().';
	}

	public function testIfCurrentIsJudgedAgainstThePresenters(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '<3.3');
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-if-current',
			[],
			static function (InvalidationScenario $scenario): void {
				self::seedLoader($scenario);
				$scenario->write('ScratchBasePresenter.php', self::basePresenterSource());
				$scenario->write('ScratchHomePresenter.php', self::presenterSource('ScratchHomePresenter', ''));
				$scenario->write('ScratchTargetPresenter.php', self::targetSource('int $id'));
				$scenario->write('page.latte', <<<'LATTE'
{ifCurrent Missing:}{='current'}{/ifCurrent}
{ifCurrent Home:}{='current'}{/ifCurrent}
{ifCurrent :Target:show 'x'}{='current'}{/ifCurrent}
{ifCurrent :Target:show [id => 5, other => 1]}{='current'}{/ifCurrent}
{ifCurrent :Target:show}{='current'}{/ifCurrent}
{ifCurrent :Target:show id => 'x'}{='current'}{/ifCurrent}
{ifCurrent :Target:show args => [id => 5]}{='current'}{/ifCurrent}

LATTE);
			},
			[
				self::UNUSED_TYPE,
				...(InstalledVersionsGuard::latteMajor() === 3 ? [self::deprecated(1)] : []),
				"page.latte:1 :: orisai.nette.link.presenterNotFound :: Link destination 'Missing:' names presenter "
					. "'Missing', but class ScratchMissingPresenter does not exist.",
				...(InstalledVersionsGuard::latteMajor() === 3 ? [self::deprecated(2), self::deprecated(3)] : []),
				"page.latte:3 :: orisai.nette.link.argumentType :: Link destination ':Target:show': parameter \$id of "
					. 'ScratchTargetPresenter::actionShow() expects int, string given, which nette/application does not convert.',
				...(InstalledVersionsGuard::latteMajor() === 3 ? [
					self::deprecated(4),
					"page.latte:4 :: orisai.nette.link.possiblyUndefinedParameter :: Link destination ':Target:show' passes parameter "
						. "'other', which ScratchTargetPresenter::actionShow() does not declare and no known code reads.",
				] : [
					"page.latte:4 :: orisai.nette.link.argumentType :: Link destination ':Target:show': parameter \$id of "
						. 'ScratchTargetPresenter::actionShow() expects int, array<string, int> given, which nette/application does not convert.',
				]),
				...(InstalledVersionsGuard::latteMajor() === 3 ? [
					self::deprecated(5),
					self::deprecated(6),
					"page.latte:6 :: orisai.nette.link.ifCurrentNamedArgument :: {ifCurrent} passes named argument 'id', which "
						. 'isLinkCurrent() does not take: PHP throws an Error.',
					self::deprecated(7),
				] : [
					"page.latte:6 :: orisai.nette.link.argumentType :: Link destination ':Target:show': parameter \$id of "
						. 'ScratchTargetPresenter::actionShow() expects int, string given, which nette/application does not convert.',
					"page.latte:7 :: orisai.nette.link.possiblyUndefinedParameter :: Link destination ':Target:show' passes parameter "
						. "'args', which ScratchTargetPresenter::actionShow() does not declare and no known code reads.",
				]),
			],
		);
	}

	private static function unknownPresenter(int $line, string $destination): string
	{
		return "widget.latte:$line :: orisai.nette.link.presenterOpaque :: Link destination '$destination' depends on the "
			. 'presenter rendering the template, which is not known: the link is not checked.';
	}

	private static function deprecated(int $line): string
	{
		return "page.latte:$line :: orisai.nette.latte.deprecated :: Tag {ifCurrent} is deprecated, use "
			. "{if isLinkCurrent('...')} instead";
	}

	/**
	 * @param bool $missingPage whether the target requires a parameter the template does not pass
	 * @return list<string>
	 */
	private static function presenterErrors(bool $missingPage): array
	{
		$missing = "page.latte:5 :: orisai.nette.link.missingArgument :: Link destination ':Target:show' passes no value "
			. 'for $page, which ScratchTargetPresenter::actionShow() requires.';

		return [
			"page.latte:1 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'sort!' names signal "
				. "'sort', but ScratchGuestPresenter has no public method handleSort().",
			"page.latte:2 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'sort!' names signal "
				. "'sort', but ScratchGuestPresenter has no public method handleSort().",
			"page.latte:3 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
				. 'but ScratchGuestPresenter has no public method handleNope().',
			"page.latte:3 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
				. 'but ScratchHomePresenter has no public method handleNope().',
			"page.latte:4 :: orisai.nette.link.presenterNotFound :: Link destination 'Missing:' names presenter "
				. "'Missing', but class ScratchMissingPresenter does not exist.",
			...($missingPage ? [$missing] : []),
			"page.latte:6 :: orisai.nette.link.presenterNotFound :: Link destination 'Missing:' names presenter "
				. "'Missing', but class ScratchMissingPresenter does not exist.",
			...(ApplicationVersion::atLeast('3.2.0') ? [
				"page.latte:7 :: orisai.nette.link.invalidDestination :: Link destination ':Target:show#top' holds a '//', a "
					. 'query or a fragment, which isLinkCurrent() does not parse on nette/application 3.2 and newer: Nette '
					. 'reads them as a part of the presenter or the action name.',
			] : []),
		];
	}

	/**
	 * @return array<string, string>
	 */
	protected function scratchParameters(string $scratchDir): array
	{
		return ['orisai.nette.dic.containerLoader' => $scratchDir . '/src/loader.php'];
	}

	private static function seedLoader(InvalidationScenario $scenario): void
	{
		$scenario->write('loader.php', <<<'PHP'
<?php declare(strict_types = 1);

return new Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer('Scratch*Presenter');

PHP);
	}

	private static function seedWidgets(InvalidationScenario $scenario): void
	{
		self::seedLoader($scenario);
		$scenario->write('ScratchBaseWidget.php', self::baseWidgetSource());
		$scenario->write('ScratchWidgetA.php', self::widgetSource('ScratchWidgetA', self::handleSource()));
		$scenario->write('ScratchWidgetB.php', self::widgetSource('ScratchWidgetB', ''));
		$scenario->write('widget.latte', <<<'LATTE'
<a n:href="toggle! 5">toggle</a>
<a href="{link nope!}">nope</a>
<a href="{link toggle! 'x'}">toggle</a>
<a href="{plink nope!}">presenter</a>
<a href="{plink :Missing:}">missing</a>
<a href="{plink Missing:}">relative</a>
<a href="{link $control->getUniqueId()}">dynamic</a>

LATTE);
	}

	private static function seedPresenters(InvalidationScenario $scenario): void
	{
		self::seedLoader($scenario);
		$scenario->write('ScratchBasePresenter.php', self::basePresenterSource());
		$scenario->write(
			'ScratchHomePresenter.php',
			self::presenterSource('ScratchHomePresenter', "\n\tpublic function handleSort(): void\n\t{\n\t}\n"),
		);
		$scenario->write('ScratchGuestPresenter.php', self::presenterSource('ScratchGuestPresenter', ''));
		$scenario->write('ScratchTargetPresenter.php', self::targetSource('int $id'));
		$scenario->write('page.latte', <<<'LATTE'
<a href="{plink sort!}">sort</a>
<a n:href="sort!">sort</a>
<a href="{link nope!}">nope</a>
<a href="{link Missing:}">missing</a>
<a href="{link :Target:show 5}">target</a>
{if isLinkCurrent('Missing:')}current{/if}
{if isLinkCurrent(':Target:show#top', 5)}current{/if}

LATTE);
	}

	private static function targetSource(string $parameters): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchTargetPresenter extends Nette\\Application\\UI\\Presenter
{

	public function actionShow($parameters): void
	{
	}

}

PHP;
	}

	private static function handleSource(): string
	{
		return "\n\tpublic function handleToggle(int \$id): void\n\t{\n\t}\n";
	}

	private static function baseWidgetSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

abstract class ScratchBaseWidget extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

}

PHP;
	}

	private static function widgetSource(string $className, string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends ScratchBaseWidget
{
$members
}

PHP;
	}

	private static function panelTemplateSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchPanelTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public Nette\Application\UI\Presenter $presenter;

}

PHP;
	}

	private static function renderingControlSource(string $className, string $template, string $templateClass): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends Nette\\Application\\UI\\Control
{

	public function formatTemplateClass(): string
	{
		return $templateClass::class;
	}

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/$template');
		\$template->render();
	}

}

PHP;
	}

	private static function basePresenterSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

abstract class ScratchBasePresenter extends Nette\Application\UI\Presenter
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/page.latte');
	}

}

PHP;
	}

	private static function presenterSource(string $className, string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends ScratchBasePresenter
{
$members
}

PHP;
	}

}
