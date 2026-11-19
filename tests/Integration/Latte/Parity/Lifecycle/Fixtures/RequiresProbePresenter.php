<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures;

use Nette\Application\Attributes\Requires;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;

#[Requires(actions: ['default', 'show', 'post'])]
final class RequiresProbePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->sendResponse(new TextResponse('default'));
	}

	public function actionEdit(): void
	{
		$this->sendResponse(new TextResponse('edit'));
	}

	#[Requires(actions: 'default')]
	public function actionShow(): void
	{
		$this->sendResponse(new TextResponse('show'));
	}

	#[Requires(methods: 'POST')]
	public function actionPost(): void
	{
		$this->sendResponse(new TextResponse('post'));
	}

}
