<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\VoidResponse;

/** A presenter outside the UI layer. */
final class PlainPresenter implements IPresenter
{

	public function run(Request $request): Response
	{
		return new VoidResponse();
	}

	public function actionShow(int $id): void
	{
	}

}
