<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

/**
 * The presenter links are made from: every action ends the request before a template is looked for.
 *
 * @orisai-nette-component-scope anyone any
 */
final class SourcePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->terminate();
	}

	public function actionEdit(int $id): void
	{
		$this->terminate();
	}

	public function handleClick(int $n): void
	{
	}

	/** @deprecated */
	public function handleOld(): void
	{
	}

	protected function createComponentProbe(): ProbeControl
	{
		return new ProbeControl();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
