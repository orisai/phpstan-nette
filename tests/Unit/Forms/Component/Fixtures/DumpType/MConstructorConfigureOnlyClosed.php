<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;
use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/**
 * Constructors calling a same-class helper: a private one that only touches the renderer, private
 * ones that add a control or write `$this[...]`, and a protected one that only touches the
 * renderer. The trace reads each helper on the exact class constructed, so the shape holds what
 * the helper adds and nothing else.
 */
class ConfigureOnlyForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		$this->configureExtra();
	}

	private function configureExtra(): void
	{
		$renderer = $this->getRenderer();
		$renderer->wrappers['controls']['container'] = null;
	}

}

class BuildingHelperForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		$this->build();
	}

	private function build(): void
	{
		$this->addText('fromHelper');
	}

}

class OffsetHelperForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		$this->buildOffset();
	}

	private function buildOffset(): void
	{
		$this['fromOffset'] = new TextInput();
	}

}

class ProtectedHelperForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		$this->configureRenderProtected();
	}

	protected function configureRenderProtected(): void
	{
		$renderer = $this->getRenderer();
		$renderer->wrappers['controls']['container'] = null;
	}

}

final class ConfigureOnlyFactory_MConstructorConfigureOnly
{

	public function create(): ConfigureOnlyForm_MConstructorConfigureOnly
	{
		return new ConfigureOnlyForm_MConstructorConfigureOnly();
	}

}

final class MConstructorConfigureOnlyClosed extends Control
{

	protected function createComponentForm(): ConfigureOnlyForm_MConstructorConfigureOnly
	{
		$form = new ConfigureOnlyForm_MConstructorConfigureOnly();
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(ConfigureOnlyForm_MConstructorConfigureOnly $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{}
	}

}

/**
 * A factory returns a form whose constructor only configures it, and the caller adds its own
 * field afterwards: the shape is that field alone.
 */
final class MConstructorConfigureOnlyRebindClosed extends Control
{

	private ConfigureOnlyFactory_MConstructorConfigureOnly $factory;

	protected function createComponentForm(): ConfigureOnlyForm_MConstructorConfigureOnly
	{
		$form = $this->factory->create();
		$form->addText('extra');
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(ConfigureOnlyForm_MConstructorConfigureOnly $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{extra: string}
	}

}

final class MConstructorHelperAddStaysOpen extends Control
{

	protected function createComponentForm(): BuildingHelperForm_MConstructorConfigureOnly
	{
		$form = new BuildingHelperForm_MConstructorConfigureOnly();
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(BuildingHelperForm_MConstructorConfigureOnly $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{fromHelper: string}
	}

}

final class MConstructorHelperOffsetStaysOpen extends Control
{

	protected function createComponentForm(): OffsetHelperForm_MConstructorConfigureOnly
	{
		$form = new OffsetHelperForm_MConstructorConfigureOnly();
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(OffsetHelperForm_MConstructorConfigureOnly $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{fromOffset: string}
	}

}

final class MConstructorProtectedHelperStaysOpen extends Control
{

	protected function createComponentForm(): ProtectedHelperForm_MConstructorConfigureOnly
	{
		$form = new ProtectedHelperForm_MConstructorConfigureOnly();
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(ProtectedHelperForm_MConstructorConfigureOnly $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{}
	}

}

/**
 * An inherited (parent-declared) helper whose body adds a control, and `new X($this)` handing the
 * form under construction to another class's constructor, as a bare expression and assigned to a
 * local: the trace follows each, so the shape holds what they add.
 */
class InheritedBuilderBase_MConstructorConfigureOnly extends RawForm
{

	protected function buildControls(): void
	{
		$this->addHidden('csrf');
	}

}

class InheritedBuilderForm_MConstructorConfigureOnly extends InheritedBuilderBase_MConstructorConfigureOnly
{

	public function __construct()
	{
		parent::__construct();
		$this->buildControls();
	}

}

final class CtorSink_MConstructorConfigureOnly
{

	public function __construct(RawForm $form)
	{
		$form->addText('fromSink');
	}

}

class SinkExprForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		new CtorSink_MConstructorConfigureOnly($this);
	}

}

class SinkAssignForm_MConstructorConfigureOnly extends RawForm
{

	public function __construct()
	{
		parent::__construct();
		$sink = new CtorSink_MConstructorConfigureOnly($this);
	}

}

final class MConstructorInheritedHelperStaysOpen extends Control
{

	protected function createComponentForm(): InheritedBuilderForm_MConstructorConfigureOnly
	{
		return new InheritedBuilderForm_MConstructorConfigureOnly();
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{csrf: string|null}
	}

}

final class MConstructorNewThisSinkStaysOpen extends Control
{

	protected function createComponentForm(): SinkExprForm_MConstructorConfigureOnly
	{
		return new SinkExprForm_MConstructorConfigureOnly();
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{fromSink: string}
	}

}

final class MConstructorNewThisSinkAssignStaysOpen extends Control
{

	protected function createComponentForm(): SinkAssignForm_MConstructorConfigureOnly
	{
		return new SinkAssignForm_MConstructorConfigureOnly();
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{fromSink: string}
	}

}
