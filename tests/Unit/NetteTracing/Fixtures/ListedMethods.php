<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures;

final class ListedMethods extends ListedMethodsParent
{

	use ListsMethods;

	public function injectOwn(): string
	{
		return __METHOD__;
	}

	public function own(): string
	{
		return __METHOD__;
	}

}
