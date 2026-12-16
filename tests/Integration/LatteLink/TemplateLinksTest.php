<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteLink;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The links of a template are judged per class rendering it: `{link}` and `n:href` against the control, `{plink}`
 * against the presenter.
 */
final class TemplateLinksTest extends LatteInvalidationMatrixCase
{

	/** PHPStan's own report of a closed project on the harness's control. */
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
			],
		);
	}

	public function testAPresenterLinkIsJudgedAgainstThePresenters(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-presenter-links',
			[],
			static fn (InvalidationScenario $scenario) => self::seedPresenters($scenario),
			[
				self::UNUSED_TYPE,
				"page.latte:1 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'sort!' names signal "
					. "'sort', but ScratchGuestPresenter has no public method handleSort().",
				"page.latte:2 :: orisai.nette.link.possiblySignalNotFound :: Link destination 'sort!' names signal "
					. "'sort', but ScratchGuestPresenter has no public method handleSort().",
				"page.latte:3 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
					. 'but ScratchGuestPresenter has no public method handleNope().',
				"page.latte:3 :: orisai.nette.link.signalNotFound :: Link destination 'nope!' names signal 'nope', "
					. 'but ScratchHomePresenter has no public method handleNope().',
			],
		);
	}

	private static function seedWidgets(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchBaseWidget.php', self::baseWidgetSource());
		$scenario->write('ScratchWidgetA.php', self::widgetSource('ScratchWidgetA', self::handleSource()));
		$scenario->write('ScratchWidgetB.php', self::widgetSource('ScratchWidgetB', ''));
		$scenario->write('widget.latte', <<<'LATTE'
<a n:href="toggle! 5">toggle</a>
<a href="{link nope!}">nope</a>
<a href="{link toggle! 'x'}">toggle</a>
<a href="{plink nope!}">presenter</a>

LATTE);
	}

	private static function seedPresenters(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchBasePresenter.php', self::basePresenterSource());
		$scenario->write(
			'ScratchHomePresenter.php',
			self::presenterSource('ScratchHomePresenter', "\n\tpublic function handleSort(): void\n\t{\n\t}\n"),
		);
		$scenario->write('ScratchGuestPresenter.php', self::presenterSource('ScratchGuestPresenter', ''));
		$scenario->write('page.latte', <<<'LATTE'
<a href="{plink sort!}">sort</a>
<a n:href="sort!">sort</a>
<a href="{link nope!}">nope</a>

LATTE);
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
