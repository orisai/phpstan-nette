<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use function rand;
use function settype;

final class LocalNamePresenter extends Presenter
{

	private const PREFIX = 'pre';

	public function __construct()
	{
		parent::__construct();
		$name = 'single';
		$this->addComponent(new Control(), $name);
		$joined = self::PREFIX . '_joined';
		$this->addComponent(new Control(), $joined);
		$either = 'first';
		if (rand(0, 1) === 1) {
			$either = 'second';
		}

		$this->addComponent(new Control(), $either);
		foreach (['looped', 'twice'] as $item) {
			$this->addComponent(new Control(), $item);
		}

		$this->addComponent(new Control(), 'plain');
	}

	public function actionDefault(): void
	{
		$this['single']->getName();
		$this['pre_joined']->getName();
		$this['first']->getName();
		$this['second']->getName();
		$this['looped']->getName();
		$this['plain']->getName();
	}

}

final class LocalNameWrittenPresenter extends Presenter
{

	public function __construct()
	{
		parent::__construct();
		$name = 'typed';
		settype($name, 'string');
		$this->addComponent(new Control(), $name);
		$appended = 'pre';
		$appended .= '_suf';
		$this->addComponent(new Control(), $appended);
	}

	public function actionDefault(): void
	{
		$this['typed']->getName();
		$this['nope']->getName();
	}

}
