<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function ucfirst;

// A template rendered by several classes reads their children per renderer: the type joins what each renderer's
// factory gives, a name some renderers lack is possibly missing, one none has certainly missing, and a factory added to
// one renderer in its own file reaches the template on a warm run as on a cold one.
final class TemplateComponentReadsTest extends LatteInvalidationMatrixCase
{

	private const EXTRA_MISSING = "Component 'extra' may not exist on ScratchBaseWidget.";

	private const NOPE = "orisai.nette.component.noSuchComponent :: Component 'nope' does not exist on ScratchBaseWidget.";

	public function testTheReadsOfASharedTemplateAreJudgedPerRenderer(): void
	{
		$this->assertScenario(
			'template-component-reads',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::widgetSource('ScratchWidgetB', self::factorySource('extra', 'ScratchChild')),
					),
					'expect' => [
						'widget.latte:11 :: ' . self::NOPE,
						'widget.latte:3 :: ' . self::NOPE,
						'widget.latte:4 :: phpstan.dumpType :: Dumped type: ScratchChild|ScratchSpecialChild',
						'widget.latte:5 :: phpstan.dumpType :: Dumped type: ScratchChild',
						'widget.latte:8 :: phpstan.dumpType :: Dumped type: Nette\ComponentModel\IComponent',
					],
					'reanalysed' => ['ScratchWidgetB.php', 'widget.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::widgetSource('ScratchWidgetB', ''),
					),
					'expect' => self::seededWidgetErrors(),
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchChild.php', self::childSource('ScratchChild'));
				$scenario->write('ScratchSpecialChild.php', self::childSource('ScratchSpecialChild'));
				$scenario->write('ScratchBaseWidget.php', self::baseWidgetSource());
				$scenario->write(
					'ScratchWidgetA.php',
					self::widgetSource(
						'ScratchWidgetA',
						self::factorySource('child', 'ScratchSpecialChild') . self::factorySource(
							'extra',
							'ScratchChild',
						),
					),
				);
				$scenario->write('ScratchWidgetB.php', self::widgetSource('ScratchWidgetB', ''));
				$scenario->write('widget.latte', self::widgetTemplateSource());
			},
			self::seededWidgetErrors(),
		);
	}

	// `$presenter` is the renderer where it is a presenter: a template every presenter renders reads the children of each.
	// A read inside {try} is guarded where it may succeed and reported where it never can.
	public function testAPresenterReadOfASharedTemplateIsJudgedPerPresenter(): void
	{
		$this->assertScenario(
			'template-component-presenter-reads',
			[],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchChild.php', self::childSource('ScratchChild'));
				$scenario->write('ScratchSpecialChild.php', self::childSource('ScratchSpecialChild'));
				$scenario->write('ScratchBasePresenter.php', self::basePresenterSource());
				$scenario->write(
					'ScratchHomePresenter.php',
					self::presenterSource('ScratchHomePresenter', self::factorySource('bar', 'ScratchSpecialChild')),
				);
				$scenario->write('ScratchGuestPresenter.php', self::presenterSource('ScratchGuestPresenter', ''));
				$scenario->write('page.latte', <<<'LATTE'
{do \PHPStan\dumpType($presenter['crumbs'])}
{if $presenter['bar']->getName()}{/if}
{ifset $presenter['bar']}{control bar}{/ifset}
{try}{$presenter['bar']->getName()}{control bar}{/try}
{try}{control nope}{/try}

LATTE);
			},
			[
				'page.latte:1 :: phpstan.dumpType :: Dumped type: ScratchChild',
				"page.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: Component 'bar' may not exist on "
					. 'ScratchBasePresenter.',
				"page.latte:5 :: orisai.nette.component.noSuchComponent :: Component 'nope' does not exist on "
					. 'ScratchBasePresenter.',
			],
		);
	}

	/**
	 * @return list<string>
	 */
	private static function seededWidgetErrors(): array
	{
		return [
			'widget.latte:10 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:11 :: ' . self::NOPE,
			'widget.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:3 :: ' . self::NOPE,
			'widget.latte:4 :: phpstan.dumpType :: Dumped type: ScratchChild|ScratchSpecialChild',
			'widget.latte:5 :: phpstan.dumpType :: Dumped type: mixed',
			'widget.latte:8 :: phpstan.dumpType :: Dumped type: Nette\ComponentModel\IComponent',
		];
	}

	private static function widgetTemplateSource(): string
	{
		return <<<'LATTE'
{control child}
{control extra}
{control nope}
{do \PHPStan\dumpType($control['child'])}
{do \PHPStan\dumpType($control->getComponent('extra', false))}
{ifset $control['extra']}{control extra}{/ifset}
{var $name = 'extra' . rand()}
{do \PHPStan\dumpType($control[$name])}
{control $name}
{$control['extra']->getName()}
{control nope:part}
{if ($control['nope'] ?? null) !== null}{/if}
{if isset($control['nope'])}{control nope}{/if}

LATTE;
	}

	private static function factorySource(string $name, string $class): string
	{
		$method = 'createComponent' . ucfirst($name);

		return <<<PHP

	protected function $method(): $class
	{
		return new $class();
	}

PHP;
	}

	private static function childSource(string $className): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

	public function renderPart(): void
	{
	}

}

PHP;
	}

	private static function baseWidgetSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

abstract class ScratchBaseWidget extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

	protected function createComponentChild(): Nette\Application\UI\Control
	{
		return new ScratchChild();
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

	public function formatTemplateClass(): ?string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/page.latte');
	}

	protected function createComponentCrumbs(): ScratchChild
	{
		return new ScratchChild();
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
