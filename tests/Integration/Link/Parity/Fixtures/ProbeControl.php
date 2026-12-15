<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Control;

final class ProbeControl extends Control
{

	/** @var list<string> */
	public static array $created = [];

	public function __construct()
	{
		self::$created[] = 'probe';
	}

	public function handleToggle(int $id): void
	{
	}

	protected function createComponentInner(): InnerControl
	{
		return new InnerControl();
	}

}
