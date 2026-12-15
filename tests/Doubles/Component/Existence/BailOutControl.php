<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class BailOutControl extends Control
{

	public function __construct(bool $flag)
	{
		if ($flag) {
			$this->addComponent(new Control(), 'maybe');
		}
	}

	public function render(): bool
	{
		return isset($this['maybe']['inner']);
	}

	/**
	 * @param \Tests\Nowhere\Unknown $unknown
	 */
	public function unknownReceiver($unknown): bool
	{
		return isset($unknown['child']);
	}

}
