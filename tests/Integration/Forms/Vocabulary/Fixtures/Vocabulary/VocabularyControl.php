<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Vocabulary\Fixtures\Vocabulary;

use Nette\Application\UI\Control;
use Nette\Forms\Form;
use function PHPStan\dumpType;

final class VocabularyControl extends Control
{

	public function render(): void
	{
		dumpType($this['maybe']->getValues('array'));
		dumpType($this['looped']->getValues('array'));
		dumpType($this['anyName']->getValues('array'));
		dumpType($this['unread']->getValues('array'));
	}

	protected function createComponentMaybe(): Form
	{
		$form = new Form();
		$form->addText('first');
		(new VocabularyFields())->maybe($form);

		return $form;
	}

	protected function createComponentLooped(): Form
	{
		$form = new Form();
		$form->addText('first');
		(new VocabularyFields())->looped($form);

		return $form;
	}

	protected function createComponentAnyName(): Form
	{
		$form = new Form();
		$form->addText('first');
		(new VocabularyFields())->anyName($form);

		return $form;
	}

	protected function createComponentUnread(): Form
	{
		$form = new Form();
		$form->addText('first');
		(new VocabularyFields())->unread($form);

		return $form;
	}

}
