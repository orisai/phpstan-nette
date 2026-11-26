<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

final class InjectionTargetMaker
{

	public function make(): InjectionTarget
	{
		return new InjectionTarget();
	}

}
