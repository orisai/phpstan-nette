<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use LogicException;
use Nette\Application\UI\Presenter;

final class DestinationKindPresenter extends Presenter
{

	public function links(DestinationKind $kind, int $number): void
	{
		$this->link($kind->destination());
		$this->link($this->ofKind($kind));
		$this->link($this->matched($number));
		$this->link($kind->value);
	}

	private function ofKind(DestinationKind $kind): string
	{
		return $kind->destination();
	}

	private function matched(int $number): string
	{
		return match ($number) {
			1 => Destinations::MISSING,
			2 => Destinations::LISTING,
			default => throw new LogicException(),
		};
	}

}
