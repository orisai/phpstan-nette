<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesDeep
{

	/**
	 * @param list<Holding> $holdings
	 * @param array<string, list<Holding>> $nested
	 */
	public function give(Holding $holding, array $holdings, array $nested, DeepHelper $helper): void
	{
		$helper->dropCopy($holding);
		$helper->dropDeep($nested);
		$helper->dropMapped($holdings);
		$helper->forward($holding);
	}

}
