<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes\Fixtures;

use Nette\Application\UI\Control;

final class LinkingControl extends Control
{

	/**
	 * @param array<mixed>|mixed $args
	 */
	public function link(string $destination, $args = []): string
	{
		return "link($destination)";
	}

}
