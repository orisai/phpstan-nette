<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;

/** A grid outside first-party code whose constructor adds it to the container it is given, as a vendor data grid does. */
class VendorGrid extends Control
{

	/** @var list<callable(): void> */
	public array $onRender = [];

	public function __construct(?IContainer $parent = null, ?string $name = null)
	{
		if ($parent !== null) {
			$parent->addComponent($this, $name);
		}
	}

	/**
	 * @return static
	 */
	public function setRemember(bool $remember): self
	{
		return $this;
	}

	public function addAction(string $name): VendorAction
	{
		return new VendorAction($name);
	}

}
