<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Utils\ArrayHash;
use function PHPStan\dumpType;

final class HandlerSenderSearchValues
{

	public string $q;

}

/**
 * nette/forms dispatches handlers by type: a later parameter gets the object only where typed as its class.
 */
final class HandlerSenderValues extends Control
{

	public function __construct()
	{
		$this['searchForm']['address']->onValidate[] = [$this, 'addressValidated'];
	}

	protected function createComponentSearchForm(): Form
	{
		$form = new Form();
		$form->addText('q');
		$form->addContainer('address')->addText('street');
		$form->onSuccess[] = [$this, 'searchSucceeded'];
		$form->onSuccess[] = [$this, 'hashSucceeded'];
		$form->onSuccess[] = [$this, 'untypedSucceeded'];
		$form->onSuccess[] = [$this, 'mappedSucceeded'];

		return $form;
	}

	public function searchSucceeded(Form $form, array $values): void
	{
		dumpType($form['q']); // => Nette\Forms\Controls\TextInput
		dumpType($values['q']); // => mixed
	}

	public function hashSucceeded(Form $form, ArrayHash $values): void
	{
		dumpType($values['q']); // => mixed
	}

	/**
	 * @param mixed $values
	 */
	public function untypedSucceeded(Form $form, $values): void
	{
		dumpType($values['q']); // => mixed
	}

	public function mappedSucceeded(Form $form, HandlerSenderSearchValues $values): void
	{
		dumpType($values); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\HandlerSenderSearchValues
	}

	public function addressValidated(Container $container, array $values): void
	{
		dumpType($values['street']); // => mixed
	}

}
