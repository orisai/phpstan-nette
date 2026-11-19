<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures;

use Nette\DI\Attributes\Inject;
use stdClass;

final class InjectedService
{

	private stdClass $fromMethod;

	/** @inject */
	public stdClass $annotated;

	#[Inject]
	public stdClass $attributed;

	private stdClass $never;

	public stdClass $notInjected;

	private stdClass $fromProtected;

	public function injectDependency(stdClass $dependency): void
	{
		$this->fromMethod = $dependency;
	}

	protected function injectProtected(stdClass $dependency): void
	{
		$this->fromProtected = $dependency;
	}

	public function read(): string
	{
		return $this->fromMethod::class . $this->never::class . $this->fromProtected::class;
	}

}
