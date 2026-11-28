<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class SelectingPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['selected']->getName();
	}

	public function handleCity(): void
	{
		$this->invalidate(['street' => static fn ($value): array => [$value => $value]]);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('street', 'Street');

		return $form;
	}

	/**
	 * @param array<mixed> $forward
	 */
	private function invalidate(array $forward): void
	{
		foreach ($forward as $key => $element) {
			if ($element instanceof Closure) {
				$items = $element(1);
				$this['form'][$key]->setItems($items);
			}
		}
	}

}
