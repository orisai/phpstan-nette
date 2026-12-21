<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;
use function is_string;

final class PassedOtherParametersPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$parameters = $this->getParameters();
		$this->export($parameters, $this->getParameters());
	}

	/**
	 * @param array<string, mixed> $first
	 * @param array<string, mixed> $parameters
	 */
	private function export(array $first, array $parameters): void
	{
		if (is_string($first['format']) && ($first['format'] === 'export' || $parameters['format'] === 'export')) {
			$this->sendJson(['exported' => true]);
		}
	}

}
