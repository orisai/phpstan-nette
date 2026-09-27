<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use Nette\Forms\Container;
use function PHPStan\dumpType;

final class MAnnotationPhpstanAssertNarrows extends Control
{

	/** @phpstan-assert AppForm $form */
	private function assertArticleForm(Container $form): void
	{
		if (!$form instanceof AppForm) {
			throw new \RuntimeException();
		}
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('assertField');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['assertField']); // => Nette\Forms\Controls\TextInput
	}

}
