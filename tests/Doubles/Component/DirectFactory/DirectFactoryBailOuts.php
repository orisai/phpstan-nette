<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

final class DirectFactoryBailOuts extends DirectFactoryControl
{

	/**
	 * @param class-string<DirectFactoryControl> $class
	 */
	public function dynamicClass(string $class): void
	{
		$class::createComponentDatagrid();
	}

	/**
	 * @param mixed $control
	 */
	public function untypedReceiver($control): void
	{
		$control->createComponentDatagrid();
	}

	public function spreadAdd(): void
	{
		$this->addComponent(...[$this->createComponentDatagrid(), 'grid']);
	}

}

function outsideAClass(): void
{
	(static function (): void {
		self::createComponentDatagrid();
	})();
}
