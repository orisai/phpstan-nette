<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Forms\Form;

final class TreeFactoryForm extends Form
{

	public function __construct(string $dynamic)
	{
		parent::__construct();
		$this->addText('title')->setRequired()->addCondition(self::Filled)->toggle('box');
		$this->addContainer('box')->setCurrentGroup(null)->addSelect('kind');
		$this->addProtection();
		$this->addCheckbox($dynamic);
	}

}
