<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class RemovesDynamically
{

	public function call(Holding $holding, string $method): void
	{
		$holding->$method();
	}

	/**
	 * @return callable
	 */
	public function named()
	{
		return 'removeComponent';
	}

}
