<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

interface InjectionTargetFactory
{

	public function create(): InjectionTarget;

}
