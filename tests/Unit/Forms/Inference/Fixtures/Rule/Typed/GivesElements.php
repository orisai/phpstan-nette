<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesElements
{

	/**
	 * @param list<Holding> $holdings
	 * @param array<string, list<Holding>> $nested
	 * @param list<string> $names
	 */
	public function give(array $holdings, array $nested, array $names, ElementHelper $helper): void
	{
		$helper->dropAll($holdings);
		$helper->dropFirst($nested);
		$helper->dropAll($names);
		$helper->dropAt($holdings);
	}

}
