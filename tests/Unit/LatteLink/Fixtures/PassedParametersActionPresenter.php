<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class PassedParametersActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->export($this->getParameters());
	}

	/**
	 * @param array<string, mixed> $parameters
	 */
	private function export(array $parameters): void
	{
		if ($parameters['action'] === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
