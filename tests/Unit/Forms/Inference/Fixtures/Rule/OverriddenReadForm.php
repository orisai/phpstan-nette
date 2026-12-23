<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Form;

class OverriddenReadForm extends Form
{

	/**
	 * @param string $name
	 */
	public function offsetGet($name): ?IComponent
	{
		return $name === 'a' ? null : parent::offsetGet($name);
	}

}
