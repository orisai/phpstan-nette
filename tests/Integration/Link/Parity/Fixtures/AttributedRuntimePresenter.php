<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\Attributes\Parameter;
use Nette\Application\UI\Presenter;
use function json_encode;

final class AttributedRuntimePresenter extends Presenter
{

	#[Parameter]
	public int $required;

	/** @var list<string> */
	public array $log = [];

	public function actionDefault(): void
	{
		$this->log[] = 'required=' . (isset($this->required) ? json_encode($this->required) : 'uninitialized');
		$this->log[] = 'getParameter(required)=' . json_encode($this->getParameter('required'));
		$this->terminate();
	}

}
