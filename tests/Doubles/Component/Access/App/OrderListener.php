<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

final class OrderListener
{

	/** @var array<callable> */
	public array $onOrder = [];

}
