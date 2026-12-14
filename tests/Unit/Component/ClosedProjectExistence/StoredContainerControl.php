<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** A container written into an array or a static property gets children through the copy. */
final class StoredContainerControl extends Control
{

	private static LoneControl $kept;

	public function throughArray(): void
	{
		$box = new LoneControl();
		$list = [$box];
		$list[0]->addComponent(new LoneControl(), 'added');
		$box['added']->getName();
	}

	public function throughArrayOffset(): void
	{
		$box = new LoneControl();
		$list = ['key' => [$box]];
		$list['key'][0]['set'] = new LoneControl();
		$box['set']->getName();
	}

	public function throughStaticProperty(): void
	{
		$box = new LoneControl();
		self::$kept = $box;
		self::$kept->addComponent(new LoneControl(), 'added');
		$box['added']->getName();
	}

	public function notStored(): void
	{
		$box = new LoneControl();
		$box->addComponent(new LoneControl(), 'added');
		$box['added']->getName();
		$box['nope']->getName();
	}

}
