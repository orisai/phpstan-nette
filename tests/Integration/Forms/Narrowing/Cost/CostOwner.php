<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope parent read
 */
abstract class CostOwner extends Control
{

	private string $label;

	public function __construct(string $label)
	{
		$this->label = $label;
	}

	public function getLabel(): string
	{
		return $this->label;
	}

	abstract protected function createComponentForm(): Form;

}
