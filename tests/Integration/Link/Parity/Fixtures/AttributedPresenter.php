<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\Attributes\Deprecated;
use Nette\Application\Attributes\Parameter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Presenter;

/** Link targets declared with PHP 8 syntax: attributes, union and mixed types. */
final class AttributedPresenter extends Presenter
{

	#[Persistent]
	public int $page = 1;

	#[Parameter]
	public int $required;

	#[Parameter]
	public ?string $optional = null;

	public function actionUnion(int|string $id): void
	{
	}

	public function actionMixed(mixed $value): void
	{
	}

	public function actionIntOrArray(int|array $value): void
	{
	}

	#[Requires(forward: true)]
	public function actionInternal(): void
	{
	}

	#[Deprecated]
	public function actionRetired(): void
	{
	}

	public function actionTerminate(): void
	{
		$this->terminate();
	}

}
