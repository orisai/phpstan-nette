<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use function assert;

final class ChoiceControl extends Control
{

	private bool $second = false;

	private Form $held;

	private ?Form $none = null;

	public function __construct(bool $second)
	{
		$this->held = $second ? self::small() : self::large();
	}

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function useSecond(): void
	{
		$this->second = true;
		$this->none = self::large();
	}

	public function render(Form $untraced): void
	{
		$template = $this->getTemplate();
		assert($template instanceof DefaultTemplate);
		$large = self::large();
		$small = self::small();
		$template->components = $this->second ? $this['large'] : $this['small'];
		$template->locals = $this->second ? $large : $small;
		$template->calls = $this->second ? self::large() : self::small();
		$template->add('added', $this->second ? $this['large'] : $this['small']);
		$template->setParameters(['set' => $this->second ? $large : $this['small']]);
		$template->rewritten = $large;
		if ($this->second) {
			$template->rewritten = $small;
			$one = self::large();
		} else {
			$one = self::small();
		}

		$template->one = $one;
		$template->held = $this->held;
		$template->nullable = $this->none;
		$template->certain = $this['large'] ?? $this['small'];
		$template->kinds = $this->second ? $this['large'] : $this['container'];
		$kind = $this->second ? $this['large'] : $this['container'];
		$template->kind = $kind;
		$forms = $this->second ? ['form' => $this['large']] : ['form' => $this['small']];
		$template->item = $forms['form'];
		$template->untraced = $this->second ? $large : $untraced;
		$some = self::large();
		if ($this->second) {
			$some = $untraced;
		}

		$template->some = $some;
		$component = $this->second ? $untraced : $this['large'];
		$template->beside = $component;
		$template->parameter = $untraced;
		$maybe = $this->second ? $large : null;
		$template->fallback = $maybe ?? $small;
		$conditional = self::small();
		if ($this->second) {
			$conditional->addText('extra');
		}

		$template->conditional = $conditional;
		$template->copy = clone $large;
		$template->render(__DIR__ . '/ChoiceControl.latte');
	}

	private static function large(): Form
	{
		$form = self::small();
		$form->addText('extra');

		return $form;
	}

	private static function small(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	protected function createComponentLarge(): Form
	{
		return self::large();
	}

	protected function createComponentSmall(): Form
	{
		return self::small();
	}

	protected function createComponentContainer(): Form
	{
		$form = self::small();
		$form->addContainer('extra')->addText('deep');

		return $form;
	}

}
