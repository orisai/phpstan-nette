<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;

final class OrderForm extends Form
{

	/** @var array<callable> */
	public array $onOrder = [];

	public function __construct()
	{
		parent::__construct();
		$this->addText('note');
	}

	public function fill(): void
	{
		$this->setDefaults([]);
	}

}
