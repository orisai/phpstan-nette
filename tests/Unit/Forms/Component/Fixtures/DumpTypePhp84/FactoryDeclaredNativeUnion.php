<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

final class FactoryDeclaredNativeUnion extends Control
{

	public bool $plain = false;

	public function read(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{}|Nette\Forms\Controls\TextInput
		dumpType($this['one']); // => Nette\Application\UI\Form{}
	}

	protected function createComponentForm(): UiForm|TextInput
	{
		return $this->plain ? new TextInput() : new UiForm();
	}

	protected function createComponentOne(): UiForm|TextInput
	{
		return new UiForm();
	}

}
