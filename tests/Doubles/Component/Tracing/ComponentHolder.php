<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Forms\Controls\TextInput;

final class ComponentHolder
{

	public TextInput $component;

	public function __construct(TextInput $component)
	{
		$this->component = $component;
	}

}
