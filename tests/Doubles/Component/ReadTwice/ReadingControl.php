<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\ReadTwice;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class ReadingControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new Form(), 'form');
	}

	public static function read(): void
	{
		$control = new self();
		$form = $control->getComponent('form');
		dumpType($form);
		$missing = $control->getComponent('Child', false);
		dumpType($missing);
		if ($control->getComponent('Child', false) === null) {
			dumpType('may be missing');
		}
	}

	protected function createComponentChild(): Form
	{
		return new Form();
	}

}
