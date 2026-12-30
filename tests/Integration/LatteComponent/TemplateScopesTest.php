<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sprintf;
use function str_replace;

/**
 * A template acts for the class rendering it: what is inside its children it may read only where they allow it, warm
 * as cold.
 */
final class TemplateScopesTest extends LatteInvalidationMatrixCase
{

	private const TEMPLATE = <<<'LATTE'
{control order}
{control order-form}
{form order-form}{input note}{/form}
{$control['order']['form']['note']->getHtmlId()}
{form edit}{input note}{/form}
{form search}{input text}{input range-from}{formContainer range}{input from}{/formContainer}{/form}
{var $order = $control['order']}
{$order['form']['note']->getHtmlId()}
{$order->title()}
{ifset $control['order']['form']}{/ifset}
{control menu}
{include part.latte}

LATTE;

	private const ORDER = <<<'PHP'
<?php declare(strict_types = 1);

%s
final class ScratchOrder extends \Nette\Application\UI\Control
{

	public function title(): string
	{
		return 'order';
	}

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('note');

		return $form;
	}

	public function render(): void
	{
	}

}

PHP;

	private const ORDER_FORM = <<<'PHP'
<?php declare(strict_types = 1);

%s
final class ScratchOrderForm extends \Nette\Application\UI\Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('note');
	}

}

PHP;

	private const WIDGET = <<<'PHP'
<?php declare(strict_types = 1);

final class %s extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentOrder(): %s
	{
		return new %s();
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

}

PHP;

	/** PHPStan's own report of a closed project on the harness's control. */
	private const UNUSED_TYPE = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never'
		. ' returns null so it can be removed from the return type.';

	private const SEARCH = "page.latte:6 :: orisai.nette.component.outsideRead :: The template reads 'from' of ScratchRange,"
		. ' which does not allow it.';

	/**
	 * @testWith ["closed"]
	 *           ["open"]
	 */
	public function testWhatIsInsideAChildIsReadOnlyWhereItAllowsIt(string $projectType): void
	{
		$this->setParameter('projectType', $projectType);
		$form = "orisai.nette.component.outsideRead :: The template reads 'form' of ScratchOrder, which does not allow it.";
		$note = "orisai.nette.component.outsideRead :: The template calls getHtmlId() on 'form-note' of ScratchOrder, which"
			. ' does not allow it.';
		$title = "menu.latte:2 :: orisai.nette.component.outsideRead :: The template reads 'order' of ScratchPage, which does"
			. ' not allow it.';
		// The class rendering the template has no factory of the order, so it is not known to be its parent.
		$menu = "menu.latte:1 :: orisai.nette.component.outsideRead :: The template calls getName() on 'form' of"
			. ' ScratchOrder, which does not allow it.';
		$harness = $projectType === 'closed' ? [self::UNUSED_TYPE] : [];
		$seeded = [
			...$harness,
			$menu,
			$title,
			'page.latte:10 :: ' . $form,
			'page.latte:2 :: ' . $form,
			'page.latte:3 :: ' . $form,
			'page.latte:4 :: ' . $note,
			"page.latte:5 :: orisai.nette.component.outsideRead :: The template reads 'note' of ScratchOrderForm, which does"
				. ' not allow it.',
			self::SEARCH,
			self::SEARCH,
			'page.latte:8 :: ' . $note,
			'part.latte:1 :: ' . $form,
		];
		$this->assertScenario(
			'template-scopes-' . $projectType,
			[
				[
					'mutate' => static function (InvalidationScenario $scenario): void {
						$scenario->write('ScratchOrder.php', sprintf(
							self::ORDER,
							'/** @orisai-nette-component-scope parent read form */',
						));
						$scenario->write('ScratchOrderForm.php', sprintf(
							self::ORDER_FORM,
							'/** @orisai-nette-component-generic */',
						));
					},
					'expect' => [...$harness, $menu, $title, self::SEARCH, self::SEARCH],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::seedPage($scenario),
					'expect' => $seeded,
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedPage($scenario),
			$seeded,
		);
	}

	public function testATagOnlyAFormTagUsesIsUsed(): void
	{
		$this->setParameter('projectType', 'closed');
		$harness = [self::UNUSED_TYPE, 'ScratchOrder.php:7 :: shipmonk.deadMethod :: Unused ScratchOrder::title'];
		$unused = 'ScratchOrderForm.php:4 :: orisai.nette.component.unusedTag :: @orisai-nette-component-scope parent'
			. ' write|read note';
		$this->assertScenario(
			'template-scopes-unused',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'page.latte',
						"{form edit}{/form}\n",
					),
					'expect' => [
						...$harness,
						$unused . ' is unused, no code does what it allows with ScratchOrderForm.',
					],
				],
			],
			static function (InvalidationScenario $scenario): void {
				self::seedPage($scenario);
				$scenario->delete('menu.latte');
				$scenario->delete('part.latte');
				$scenario->write(
					'ScratchMenu.php',
					"<?php\n\nfinal class ScratchMenu extends \\Nette\\Application\\UI\\Control\n{\n\n}\n",
				);
				$scenario->write('ScratchOrderForm.php', sprintf(
					self::ORDER_FORM,
					'/** @orisai-nette-component-scope parent write|read note */',
				));
				$scenario->write('page.latte', "{form edit}{input note}{/form}\n");
			},
			[...$harness, $unused . ": 'write' is unused, no code does what it allows with ScratchOrderForm."],
		);
	}

	public function testATemplateActsForEachOfItsRenderers(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-scopes-renderers',
			[],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchOrder.php', sprintf(self::ORDER, ''));
				foreach (['ScratchFirst' => 'ScratchOrder', 'ScratchSecond' => 'ScratchOpenOrder'] as $class => $order) {
					$scenario->write($class . '.php', sprintf(self::WIDGET, $class, $order, $order));
				}

				$scenario->write('ScratchOpenOrder.php', str_replace(
					'class ScratchOrder',
					'class ScratchOpenOrder',
					sprintf(self::ORDER, '/** @orisai-nette-component-scope anyone read */'),
				));
				$scenario->write('widget.latte', "{control order-form}\n");
			},
			[
				self::UNUSED_TYPE,
				'ScratchOpenOrder.php:7 :: shipmonk.deadMethod :: Unused ScratchOpenOrder::title',
				'ScratchOrder.php:7 :: shipmonk.deadMethod :: Unused ScratchOrder::title',
				"widget.latte:1 :: orisai.nette.component.possiblyOutsideAction :: The template reads 'form' of ScratchOrder,"
					. ' which does not allow it.',
			],
		);
	}

	private static function seedPage(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchOrder.php', sprintf(self::ORDER, ''));
		$scenario->write('ScratchOrderForm.php', sprintf(self::ORDER_FORM, ''));
		$scenario->write('ScratchMenu.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchMenu extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		/** @var ScratchPage $page */
		$page = $this->lookup(ScratchPage::class);
		$template->page = $page;
		$template->order = new ScratchOrder();
		$template->setFile(__DIR__ . '/menu.latte');
		$template->render();
	}

}

PHP);
		$scenario->write('menu.latte', "{\$order['form']->getName()}\n{\$page['order']->title()}\n");
		$scenario->write('part.latte', "{control order-form}\n");
		$scenario->write('ScratchRange.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchRange extends \Nette\Forms\Container
{

	public function __construct()
	{
		$this->addText('from');
	}

}

PHP);
		$scenario->write('ScratchPage.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchPage extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return \Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	protected function createComponentOrder(): ScratchOrder
	{
		return new ScratchOrder();
	}

	protected function createComponentMenu(): ScratchMenu
	{
		return new ScratchMenu();
	}

	protected function createComponentEdit(): ScratchOrderForm
	{
		return new ScratchOrderForm();
	}

	protected function createComponentSearch(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('text');
		$form->addComponent(new ScratchRange(), 'range');

		return $form;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/page.latte');
		$template->render();
	}

}

PHP);
		$scenario->write('page.latte', self::TEMPLATE);
	}

}
