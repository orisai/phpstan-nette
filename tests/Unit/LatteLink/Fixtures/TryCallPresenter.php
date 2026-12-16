<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class TryCallPresenter extends Presenter
{

	/**
	 * @param array<string, mixed> $params
	 */
	protected function tryCall(string $method, array $params): bool
	{
		return parent::tryCall($method, $params);
	}

}
