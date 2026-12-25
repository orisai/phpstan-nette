<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use function assert;

final class DynamicNameControl extends Control
{

	/** @var array<string, int> */
	public array $more = [];

	public string $name = 'x';

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		assert($template instanceof DefaultTemplate);
		$first = self::form();
		$template->first = $first;
		$template->add($this->name, $first);
		$second = self::form();
		$template->setParameters(['second' => $second] + $this->more);
		$third = self::form();
		$template->setParameters(['third' => $third, $this->name => 1]);
		$fourth = self::form();
		$template->setParameters(['fourth' => $fourth, 'nested' => ['form' => $fourth]]);
		$template->render(__DIR__ . '/DynamicNameControl.latte');
	}

	private static function form(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
