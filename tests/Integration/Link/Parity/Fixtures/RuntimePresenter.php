<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Presenter;
use function func_get_args;
use function json_encode;

/** Records what the request lifecycle hands to action and render methods; every render ends the request. */
final class RuntimePresenter extends Presenter
{

	/** @var list<string> */
	public array $log = [];

	public function actionShow(int $id): void
	{
		$this->log[] = 'actionShow' . json_encode(func_get_args());
	}

	public function renderShow(string $slug): void
	{
		$this->log[] = 'renderShow' . json_encode(func_get_args());
		$this->terminate();
	}

	public function actionClash(int $id): void
	{
		$this->log[] = 'actionClash' . json_encode(func_get_args());
	}

	/**
	 * @param array<mixed> $id
	 */
	public function renderClash(array $id): void
	{
		$this->log[] = 'renderClash' . json_encode(func_get_args());
		$this->terminate();
	}

	public function renderOnly(int $id): void
	{
		$this->log[] = 'renderOnly' . json_encode(func_get_args());
		$this->terminate();
	}

	public function actionParameters(): void
	{
		$this->log[] = 'getParameter(id)=' . json_encode($this->getParameter('id'));
		$this->log[] = 'getParameter(unknown)=' . json_encode($this->getParameter('unknown'));
		$this->log[] = 'getParameters()=' . json_encode($this->getParameters());
		$this->terminate();
	}

	public function actionDefaultArgument(): void
	{
		$this->log[] = 'getParameter(unknown, fallback)=' . json_encode($this->getParameter('unknown', 'fallback'));
		$this->terminate();
	}

}
