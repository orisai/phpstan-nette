<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeConventionControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeConventionTemplate;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeDeclaredControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeFactoryControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeNewControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeOverridingControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeParentControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ClassProbeTemplate;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureBridgeLatteFactory;

// The template class a control's template is, on the installed nette/application: the class the template-class
// candidates of the render facts name.
final class TemplateClassParityTest extends BaseTestCase
{

	public function testAnOverrideCallingParentWithAClassCreatesThatClass(): void
	{
		self::assertInstanceOf(ClassProbeTemplate::class, $this->templateOf(new ClassProbeParentControl()));
	}

	public function testAnOverrideUsingAnInjectedFactoryCreatesTheClassItAsksFor(): void
	{
		$template = $this->templateOf(new ClassProbeFactoryControl($this->factory()));

		self::assertInstanceOf(ClassProbeTemplate::class, $template);
	}

	public function testAnOverrideReturningANewTemplateCreatesThatClass(): void
	{
		self::assertInstanceOf(ClassProbeTemplate::class, $this->templateOf(new ClassProbeNewControl()));
	}

	public function testTheConventionTemplateClassIsCreatedWithoutAnOverride(): void
	{
		self::assertInstanceOf(
			ClassProbeConventionTemplate::class,
			$this->templateOf(new ClassProbeConventionControl()),
		);
	}

	// An ancestor's override the class's own override does not call never runs: its class is not created.
	public function testAnOverriddenAncestorOverrideNotCalledCreatesNothing(): void
	{
		$template = $this->templateOf(new ClassProbeOverridingControl());

		self::assertNotInstanceOf(ClassProbeTemplate::class, $template);
		self::assertInstanceOf(DefaultTemplate::class, $template);
	}

	// A declared $template type is the author's binding, not what runs: the convention and the factory choose the class.
	public function testADeclaredTemplateTypeDoesNotChooseTheClass(): void
	{
		$template = $this->templateOf(new ClassProbeDeclaredControl());

		self::assertNotInstanceOf(ClassProbeTemplate::class, $template);
		self::assertInstanceOf(DefaultTemplate::class, $template);
	}

	private function templateOf(Control $control): object
	{
		$control->setTemplateFactory($this->factory());

		return $control->getTemplate();
	}

	private function factory(): TemplateFactory
	{
		return new TemplateFactory(new FixtureBridgeLatteFactory());
	}

}
