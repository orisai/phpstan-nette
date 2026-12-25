<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use function assert;

final class WaysControl extends Control
{

	private FormFactory $factory;

	private Form $held;

	public function __construct(FormFactory $factory)
	{
		$this->factory = $factory;
		$this->held = new Form();
		$this->held->addText('name');
	}

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		assert($template instanceof DefaultTemplate);
		$template->component = $this['edit'];
		$local = new Form();
		$local->addText('name');
		$template->local = $local;
		$local->addText('later');
		$template->add('added', $this['edit']);
		$own = new Form();
		$own->addText('name');
		$template->add('addedLocal', $own);
		$template->setParameters(['set' => $this['edit'], 'setLocal' => $own]);
		$template->created = $this->factory->create();
		$template->built = $this->build();
		$template->held = $this->held;
		$template->fresh = new Form();
		$template->fresh->addText('name');
		$template->list = ['edit' => $this['edit']];
		$template->render(__DIR__ . '/WaysControl.latte', ['passed' => $this['edit']]);
	}

	private function build(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
