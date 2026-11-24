<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

final class TreeMaker
{

	public static function make(): TreeBuilt
	{
		return new TreeBuilt();
	}

	public function build(): TreeBuilt
	{
		$built = new TreeBuilt();
		$built->addComponent(new TreeLeaf(), 'extra');

		return $built;
	}

}
