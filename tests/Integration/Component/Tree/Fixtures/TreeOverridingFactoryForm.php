<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Stringable;

final class TreeOverridingFactoryForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText('title');
		$this->addContainer('box')->addText('inner');
	}

	/**
	 * @param string|Stringable|null $label
	 */
	public function addText(string $name, $label = null, ?int $cols = null, ?int $maxLength = null): TextInput
	{
		return $this[$name] = new TreeTextInput();
	}

}
