<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

final class TreeOwnerChild extends TreeOwner
{

	protected function createComponentGrid(): TreeOtherChild
	{
		return new TreeOtherChild();
	}

}
