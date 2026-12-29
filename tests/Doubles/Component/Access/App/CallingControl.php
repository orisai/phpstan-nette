<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function call_user_func;

/**
 * @orisai-nette-component-scope parent add|remove|change open
 */
final class CallingControl extends Control
{

	/** @var callable */
	private $decorate;

	/** @var array<callable> */
	public array $onBuild = [];

	public function __construct(callable $decorate)
	{
		$this->decorate = $decorate;
	}

	public function reload(): void
	{
		($this->decorate)($this['form']);
		($this->decorate)($this);
		($this->decorate)($this['form']['note']);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');
		($this->decorate)($form);
		call_user_func($this->decorate, $form);
		$this->onBuild($form);
		$own = static function (Form $form): void {
			$form->addText('own');
		};
		$own($form);

		return $form;
	}

	protected function createComponentOpen(): Form
	{
		$form = new Form();
		($this->decorate)($form);

		return $form;
	}

}
