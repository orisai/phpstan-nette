<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * A component attached under a computed name: it contributes no value, only the name axis records a lost name.
 */
final class DynamicNameRenderer
{

	private string $dynamic;

	public function __construct(string $dynamic)
	{
		$this->dynamic = $dynamic;
	}

	public function createComponentDynamicForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('known');
		$form->addSubmit($this->dynamic);

		return $form;
	}

}
