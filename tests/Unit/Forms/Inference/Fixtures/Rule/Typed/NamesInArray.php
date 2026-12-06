<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class NamesInArray
{

	/**
	 * @return array{Holding, string}
	 */
	public function assembled(Holding $holding): array
	{
		$callable = [$holding];
		$callable[] = 'removeComponent';

		return $callable;
	}

}
