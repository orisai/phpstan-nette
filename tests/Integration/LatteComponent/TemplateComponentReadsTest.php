<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function ucfirst;

// A template rendered by several classes reads their children per renderer in a closed project: the type joins what each
// renderer's factory gives, a name some renderers lack is possibly missing, one none has certainly missing, and a factory
// added to one renderer in its own file reaches the template on a warm run as on a cold one. In an open project the
// renderers extending the abstract class rendering the template are its subclasses: the template reads as the class
// declares (design-rulings.md, "We follow calls to prove them"), a name it does not define possibly missing.
final class TemplateComponentReadsTest extends LatteInvalidationMatrixCase
{

	private const EXTRA_MISSING = "Component 'extra' may not exist on ScratchBaseWidget.";

	private const NOPE = "orisai.nette.component.noSuchComponent :: Component 'nope' does not exist on ScratchBaseWidget.";

	private const NOPE_POSSIBLY = 'orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'nope' may not exist on ScratchBaseWidget.";

	// PHPStan's own report of a closed project on the harness's control.
	private const UNUSED_TYPE = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never'
		. ' returns null so it can be removed from the return type.';

	public function testTheReadsOfASharedTemplateAreJudgedPerRenderer(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-component-reads',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::widgetSource('ScratchWidgetB', self::factorySource('extra', 'ScratchChild')),
					),
					'expect' => [
						self::UNUSED_TYPE,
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
			static fn (InvalidationScenario $scenario) => self::seedWidgets($scenario),
			self::seededWidgetErrors(),
		);
	}

	// The subclasses' factories do not reach the abstract renderer's template in an open project: the template reads
	// what ScratchBaseWidget defines, before and after a subclass adds a factory; a renderer no longer extending it is a
	// renderer of its own, joined.
	public function testAnOpenProjectReadsTheTemplateOfAnAbstractRendererAsTheRendererDeclares(): void
	{
		$expected = [
			'widget.latte:10 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:11 :: ' . self::NOPE_POSSIBLY,
			'widget.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:3 :: ' . self::NOPE_POSSIBLY,
			'widget.latte:4 :: phpstan.dumpType :: Dumped type: ScratchChild',
			'widget.latte:5 :: phpstan.dumpType :: Dumped type: mixed',
			'widget.latte:8 :: phpstan.dumpType :: Dumped type: Nette\ComponentModel\IComponent',
		];
		$this->assertScenario(
			'template-component-open-reads',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::widgetSource('ScratchWidgetB', self::factorySource('extra', 'ScratchChild')),
					),
					'expect' => $expected,
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchWidgetB.php',
						self::unrelatedWidgetSource('ScratchWidgetB', self::factorySource('extra', 'ScratchChild')),
					),
					'expect' => [
						'widget.latte:1 :: ' . self::possibly('child'),
						'widget.latte:10 :: ' . self::possibly('extra'),
						'widget.latte:11 :: ' . self::possibly('nope'),
						'widget.latte:2 :: ' . self::possibly('extra'),
						'widget.latte:3 :: ' . self::possibly('nope'),
						'widget.latte:4 :: ' . self::possibly('child'),
						'widget.latte:4 :: phpstan.dumpType :: Dumped type: mixed~null',
						'widget.latte:5 :: phpstan.dumpType :: Dumped type: mixed',
						'widget.latte:8 :: phpstan.dumpType :: Dumped type: Nette\ComponentModel\IComponent',
					],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedWidgets($scenario),
			$expected,
		);
	}

	// `$presenter` is the renderer where it is a presenter: a template every presenter renders reads the children of each.
	// A read inside {try} is guarded where it may succeed and reported where it never can.
	public function testAPresenterReadOfASharedTemplateIsJudgedPerPresenter(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-component-presenter-reads',
			[],
			static fn (InvalidationScenario $scenario) => self::seedPresenters($scenario),
			[
				self::UNUSED_TYPE,
				'page.latte:1 :: phpstan.dumpType :: Dumped type: ScratchChild',
				'page.latte:2 :: if.condNotBoolean :: Only booleans are allowed in an if condition, string|null given.',
				"page.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: Component 'bar' may not exist on "
					. 'ScratchBasePresenter.',
				"page.latte:5 :: orisai.nette.component.noSuchComponent :: Component 'nope' does not exist on "
					. 'ScratchBasePresenter.',
			],
		);
	}

	// In an open project the presenters' template reads as the abstract presenter rendering it defines: `nope` may be
	// declared by a subclass elsewhere, so the read inside {try} is guarded.
	public function testAnOpenProjectReadsThePresentersTemplateAsTheAbstractPresenterDeclares(): void
	{
		$this->assertScenario(
			'template-component-open-presenter-reads',
			[],
			static fn (InvalidationScenario $scenario) => self::seedPresenters($scenario),
			[
				'page.latte:1 :: phpstan.dumpType :: Dumped type: ScratchChild',
				"page.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: Component 'bar' may not exist on "
					. 'ScratchBasePresenter.',
			],
		);
	}

	private static function possibly(string $name): string
	{
		return "orisai.nette.component.possiblyNoSuchComponent :: Component '$name' may not exist on "
			. 'Nette\Application\UI\Control.';
	}

	private static function seedWidgets(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchChild.php', self::childSource('ScratchChild'));
		$scenario->write('ScratchSpecialChild.php', self::childSource('ScratchSpecialChild'));
		$scenario->write('ScratchBaseWidget.php', self::baseWidgetSource());
		$scenario->write(
			'ScratchWidgetA.php',
			self::widgetSource(
				'ScratchWidgetA',
				self::factorySource('child', 'ScratchSpecialChild') . self::factorySource('extra', 'ScratchChild'),
			),
		);
		$scenario->write('ScratchWidgetB.php', self::widgetSource('ScratchWidgetB', ''));
		$scenario->write('widget.latte', self::widgetTemplateSource());
	}

	private static function seedPresenters(InvalidationScenario $scenario): void
	{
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
	}

	/**
	 * @return list<string>
	 */
	private static function seededWidgetErrors(): array
	{
		return [
			self::UNUSED_TYPE,
			'widget.latte:10 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:11 :: ' . self::NOPE,
			'widget.latte:2 :: orisai.nette.component.possiblyNoSuchComponent :: ' . self::EXTRA_MISSING,
			'widget.latte:3 :: ' . self::NOPE,
			'widget.latte:4 :: phpstan.dumpType :: Dumped type: ScratchChild|ScratchSpecialChild',
			'widget.latte:5 :: phpstan.dumpType :: Dumped type: ScratchChild|null',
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

	protected function createComponentChild(): Nette\Application\UI\Control
	{
		return new ScratchChild();
	}

}

PHP;
	}

	private static function unrelatedWidgetSource(string $className, string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/widget.latte');
		\$template->render();
	}
$members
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
