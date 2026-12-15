<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use DateTimeInterface;
use Nette\Application\UI\Presenter;

/** Link targets: signatures of action and render methods. */
final class TargetPresenter extends Presenter
{

	public function actionShow(int $id): void
	{
	}

	public function renderShow(string $slug): void
	{
	}

	public function renderView(int $id): void
	{
	}

	public function actionOptional(int $page = 1): void
	{
	}

	public function actionNullable(?int $id): void
	{
	}

	/**
	 * @param mixed $id
	 */
	public function actionUntyped($id): void
	{
	}

	/**
	 * @param mixed $id
	 */
	public function actionUntypedDefault($id = 5): void
	{
	}

	public function actionFlag(bool $flag): void
	{
	}

	public function actionPrice(float $price): void
	{
	}

	public function actionName(string $name): void
	{
	}

	/**
	 * @param array<mixed> $ids
	 */
	public function actionList(array $ids): void
	{
	}

	/**
	 * @param iterable<mixed> $items
	 */
	public function actionItems(iterable $items): void
	{
	}

	public function actionDate(DateTimeInterface $date): void
	{
	}

	public function actionMany(int ...$ids): void
	{
	}

	public function actionCall(callable $callback): void
	{
	}

	/** @deprecated */
	public function actionOld(): void
	{
	}

	public function actionTerminate(): void
	{
		$this->terminate();
	}

	protected function actionHidden(int $id): void
	{
	}

}
