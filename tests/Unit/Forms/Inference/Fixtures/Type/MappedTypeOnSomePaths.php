<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto;
use function PHPStan\Testing\assertType;

final class MappedTypeOnSomePaths extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		if ($this->flag) {
			$form->setMappedType(Dto::class);
		}

		$form->addText('name');

		return $form;
	}

	protected function createComponentBoth(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		if ($this->flag) {
			$form->setMappedType(Dto::class);
		} else {
			$form->setMappedType(NameDto::class);
		}

		return $form;
	}

	public function ofAnotherMethod(): void
	{
		assertType('Nette\Utils\ArrayHash{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto', $this['form']->getValues());
		assertType('array{name: string}', $this['form']->getValues('array'));
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $this['both']->getValues());
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $this['both']->values);
		assertType('string', $this['both']->getValues()->name);
	}

	public function ofALocal(): void
	{
		$form = new AppForm();
		$form->addText('name');
		if ($this->flag) {
			$form->setMappedType(Dto::class);
		}

		assertType('Nette\Utils\ArrayHash{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto', $form->getValues());
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $form->getValues(NameDto::class));
	}

	/** The last call wins on the path making it */
	public function mappedAgain(): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->setMappedType(Dto::class);
		if ($this->flag) {
			$form->setMappedType(NameDto::class);
		}

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $form->getValues());
		$form->setMappedType(NameDto::class);
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $form->getValues());
	}

	/** A path that leaves before the read does not reach it */
	public function leavingUnmapped(): void
	{
		$form = new AppForm();
		$form->addText('name');
		if ($this->flag) {
			return;
		}

		$form->setMappedType(NameDto::class);
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $form->getValues());
	}

	/** One of two objects is mapped */
	public function oneOfTwo(): void
	{
		$a = new AppForm();
		$b = new AppForm();
		$one = $this->flag ? $a : $b;
		$one->setMappedType(NameDto::class);
		assertType('Nette\Utils\ArrayHash{}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto', $a->getValues());
	}

	public function nested(): void
	{
		$form = new AppForm();
		$box = new Container();
		$form->addComponent($box, 'box');
		if ($this->flag) {
			$box->setMappedType(NameDto::class);
		}

		$box->addText('name');
		$form->addDynamic('rows', function (FormContainer $row): void {
			if ($this->flag) {
				$row->setMappedType(NameDto::class);
			}

			$row->addText('name');
		});
		assertType(
			'Nette\Utils\ArrayHash{box: Nette\Utils\ArrayHash{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto, rows: Nette\Utils\ArrayHash<Nette\Utils\ArrayHash{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto>}',
			$form->getValues(),
		);
		assertType(
			'array{box: array{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto, rows: array<int|string, array{name: string}|Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\NameDto>}',
			$form->getValues('array'),
		);
	}

	/** A record of one path only: what it says of the control holds on that path */
	public function anotherFacetOfOnePath(): void
	{
		$form = new AppForm();
		$box = new Container();
		$form->addComponent($box, 'box');
		$name = new TextInput();
		$box->addComponent($name, 'name');
		if ($this->flag) {
			$name->setDisabled();
		}

		assertType('Nette\Utils\ArrayHash{box: Nette\Utils\ArrayHash{name: string|null}}', $form->getValues());
	}

}
