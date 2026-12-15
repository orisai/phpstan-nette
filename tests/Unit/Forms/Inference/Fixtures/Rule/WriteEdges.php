<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use stdClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class WriteEdges
{

	public string $name = 'name';

	/** @var array<string, string> */
	public array $list = [];

	public function dynamicChainedAdd(): void
	{
		$form = new AppForm();
		$form->addText($this->name)->setDefaultValue('x');
	}

	public function noArgument(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->setValues();
	}

	public function unknownContainerValues(): void
	{
		$form = new AppForm();
		$form->addUpload('file');
		$form->addContainer('address')->addText('city');
		$form->setValues(['address' => $this->list]);
	}

	public function unknownValuesBesideAnUpload(): void
	{
		$form = new AppForm();
		$form->addUpload('file');
		$form->addText('a');
		$form->setValues($this->list);
	}

	/**
	 * @param WriteEdgesDto|WriteEdgesOtherDto $dto
	 */
	public function unionOfObjects($dto): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->setValues($dto);
	}

	public function objectWithHiddenProperties(WriteEdgesDto $dto): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->setValues($dto);
	}

	public function eitherArray(bool $flag): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addText('b');
		$form->setValues($flag ? ['a' => 5] : ['b' => new stdClass()]);
	}

}

final class WriteEdgesDto
{

	public static string $shared = '';

	public string $a = '';

	protected string $hidden = '';

}

final class WriteEdgesOtherDto
{

	public string $a = '';

}
