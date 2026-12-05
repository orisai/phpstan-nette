<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class Early extends Control
{

	/** @var list<self> */
	private array $copies = [];

	public function __construct()
	{
		$this->copies[] = $this->copy();
		$this['form'] = new UiForm();
	}

	public function copy(): self
	{
		return clone $this;
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
