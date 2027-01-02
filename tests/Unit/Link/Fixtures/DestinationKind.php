<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

enum DestinationKind: string
{

	case Show = 'Missing:kind';
	case Listing = 'Target:list';

	public function destination(): string
	{
		return match ($this) {
			self::Show => self::Show->value,
			self::Listing => Destinations::LISTING,
		};
	}

}
