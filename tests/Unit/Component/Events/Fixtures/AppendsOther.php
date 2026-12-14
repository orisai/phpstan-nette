<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Control;

/** Appends to an event of another class only: nothing of it runs at AppendsGrid's fire. */
final class AppendsOther extends Control
{

	/** @var list<callable(): void> */
	public array $onReload = []; // @phpstan-ignore shipmonk.deadProperty.neverRead (fired through SmartObject's magic call)

	public function wire(self $other): void
	{
		$other->onReload[] = function (): void {
			$this->template->otherOnly = true;
		};
	}

}
