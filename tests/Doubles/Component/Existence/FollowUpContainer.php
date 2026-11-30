<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use ArrayAccess;
use Nette\ComponentModel\Component;
use Nette\ComponentModel\Container;

// A container whose reads are the component model's IComponent: a read of a child no path holds names what PHPStan
// reports next on it.

/**
 * @implements ArrayAccess<string, \Nette\ComponentModel\IComponent>
 */
final class FollowUpContainer extends Container implements ArrayAccess
{

	use \Nette\ComponentModel\ArrayAccess;

	public function __construct()
	{
		$this->addComponent(new FollowUpLeaf(), 'held');
	}

	public function read(): void
	{
		$this['nope']->foo();
		$this['nope']->name;
		$this->getComponent('nope')->getName();
	}

}

final class FollowUpLeaf extends Component
{

}
