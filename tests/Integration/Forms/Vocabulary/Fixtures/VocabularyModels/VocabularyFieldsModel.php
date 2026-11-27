<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Vocabulary\Fixtures\VocabularyModels;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use function OriPhpstan\Nette\Tracing\Model\anyName;
use function OriPhpstan\Nette\Tracing\Model\maybe;
use function OriPhpstan\Nette\Tracing\Model\unread;

final class VocabularyFieldsModel
{

	public function maybe(Form $form): void
	{
		if (maybe()) {
			$form->addText('maybe');
		}
	}

	public function looped(Form $form): void
	{
		while (maybe()) {
			$form->addText('looped');
		}
	}

	public function anyName(Form $form): void
	{
		$form[anyName()] = new TextInput();
	}

	public function unread(Form $form): void
	{
		unread($form);
	}

}
