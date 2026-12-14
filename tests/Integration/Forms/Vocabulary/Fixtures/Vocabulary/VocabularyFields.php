<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Vocabulary\Fixtures\Vocabulary;

use Nette\Forms\Form;

/** The bodies the model replaces: each would add what its name says for certain. */
final class VocabularyFields
{

	public function maybe(Form $form): void
	{
		$form->addText('maybe');
	}

	public function looped(Form $form): void
	{
		$form->addText('looped');
	}

	public function anyName(Form $form): void
	{
		$form->addText('named');
	}

	public function unread(Form $form): void
	{
		$form->addText('unread');
	}

}
