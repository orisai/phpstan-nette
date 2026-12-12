<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

final class MFactoryDeclaredUnionDoc extends Control
{

	public bool $plain = false;

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}|Nette\Forms\Controls\TextInput
		if (isset($this['form'])) {
			dumpType($this['form']); // => Nette\Application\UI\Form{}|Nette\Forms\Controls\TextInput
		}

		dumpType($this->getComponent('form')); // => Nette\Application\UI\Form{}|Nette\Forms\Controls\TextInput
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm()
	{
		return $this->plain ? new TextInput() : new UiForm();
	}

}

final class MFactoryDeclaredUnionWiderNative extends Control
{

	public bool $plain = false;

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}|Nette\Forms\Controls\TextInput
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm(): IComponent
	{
		return $this->plain ? new TextInput() : new UiForm();
	}

}

final class MFactoryDeclaredDocNarrower extends Control
{

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @return UiForm
	 */
	protected function createComponentForm(): IComponent
	{
		return new UiForm();
	}

}

final class MFactoryDeclaredNativeNarrower extends Control
{

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}

final class MFactoryDeclaredUnionBodyOne extends Control
{

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm()
	{
		return new UiForm();
	}

}

class MFactoryDeclaredUnionBodyOneOpen extends Control
{

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm()
	{
		return new UiForm();
	}

}

/**
 * @template T
 */
final class MFactoryDeclaredGenericHolder extends Control
{

}

final class MFactoryDeclaredGeneric extends Control
{

	public bool $plain = false;

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\MFactoryDeclaredGenericHolder<int>
		dumpType($this['one']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @return MFactoryDeclaredGenericHolder<int>|UiForm
	 */
	protected function createComponentForm()
	{
		return $this->plain ? new MFactoryDeclaredGenericHolder() : new UiForm();
	}

	/**
	 * @return MFactoryDeclaredGenericHolder<int>|UiForm
	 */
	protected function createComponentOne()
	{
		return new UiForm();
	}

}

final class MFactoryDeclaredTemplate extends Control
{

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}
	}

	/**
	 * @template T of UiForm|TextInput
	 * @return T
	 */
	protected function createComponentForm()
	{
		return new UiForm();
	}

}

class MFactoryDeclaredStatic extends Control
{

	public bool $plain = false;

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}|static(Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\MFactoryDeclaredStatic)
		dumpType($this['self']); // => Nette\Application\UI\Form{}|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\MFactoryDeclaredStatic
	}

	/**
	 * @return static|UiForm
	 */
	protected function createComponentForm()
	{
		return $this->plain ? new static() : new UiForm();
	}

	/**
	 * @return self|UiForm
	 */
	protected function createComponentSelf()
	{
		return $this->plain ? new self() : new UiForm();
	}

}
