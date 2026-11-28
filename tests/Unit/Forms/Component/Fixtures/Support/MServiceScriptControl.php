<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support;

use Nette\Application\UI\Control;
use Nette\Forms\Form;

class MServiceScriptControl extends Control
{

	private MServiceScriptFormFactory $formFactory;

	public function __construct(MServiceScriptFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	public function createForm(?string $project): Form
	{
		$form = $this->formFactory->createForNonApp();
		$form->addHidden('action', $project === null ? 'add' : 'edit');
		$form->addCheckbox('enabled');
		$commentary = $form->addContainer('commentary');
		$commentary->addCheckbox('visible');
		$form->addSelect('type')
			->setItems(['a' => 'A', 'b' => 'B']);
		$form['type']->setPrompt('-');
		if ($project !== null) {
			$form->addText('name');
		}

		return $form;
	}

}
