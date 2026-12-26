<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures;

class ListedMethodsParent
{

	public function injectParent(): string
	{
		return __METHOD__;
	}

	public function other(): string
	{
		return __METHOD__;
	}

}
