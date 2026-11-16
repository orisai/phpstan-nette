<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Opaque;

use ArrayObject;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideChain;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideContract;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideFiller;
use function call_user_func;
use function get_class;

/**
 * @property-read Template $template
 */
final class OpaqueHandOverControl extends Control
{

	public OutsideContract $contract;

	public OpaqueHelper $helper;

	/** @var mixed */
	public $untyped;

	/** @var mixed */
	public $kept;

	public string $method = 'renderPlain';

	public function renderPlain(): void
	{
		$this->template->plain = 1;
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderInterface(): void
	{
		$this->contract->fill($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderUntyped(): void
	{
		$this->untyped->fill($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderUntypedEngine(): void
	{
		$this->untyped->addFilters($this->template->getLatte());
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderDynamic(): void
	{
		$method = $this->method;
		$this->$method($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderCallable(callable $callback): void
	{
		$callback($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderNested(): void
	{
		$this->untyped->fill(['template' => $this->template]);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderRenderer(): void
	{
		$this->untyped->fill($this);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderCallableArray(): void
	{
		$this->untyped->fill([$this, 'renderPlain']);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderByReference(): void
	{
		$template = $this->template;
		$this->helper->replace($template);
		$template->render(__DIR__ . '/opaque.latte');
	}

	public function renderStored(): void
	{
		$this->kept = $this->template;
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderCapturedByReference(): void
	{
		$template = $this->template;
		$this->untyped->later(function () use (&$template): void {
			$template = null;
		});
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderClosure(): void
	{
		$template = $this->template;
		$this->untyped->later(function () use ($template): void {
			$template->fromClosure = 1;
		});
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderNative(): void
	{
		get_class($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderNativeCallback(): void
	{
		call_user_func([$this->helper, 'fill'], $this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderInternalClass(): void
	{
		(new ArrayObject())->offsetSet('template', $this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderFirstPartyHelper(): void
	{
		$this->helper->fill($this->template);
		OpaqueHelper::decorate($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderFollowedVendor(): void
	{
		(new OutsideFiller())->fill($this->template);
		OutsideFiller::touch($this);
		new OutsideFiller($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderTooDeep(): void
	{
		OutsideChain::a1($this->template);
		$this->template->render(__DIR__ . '/opaque.latte');
	}

	public function renderModelled(): void
	{
		$this->redrawControl();
		$this->getPresenter()->getName();
		$this->template->render(__DIR__ . '/opaque.latte');
	}

}
