<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

interface MUnfollowedFactoryResultGenerated
{

	public function create(): ApplicationForm;

}

interface MUnfollowedFactoryResultImplemented
{

	public function create(): ApplicationForm;

}

final class MUnfollowedFactoryResultImplementation implements MUnfollowedFactoryResultImplemented
{

	public function create(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');

		return $form;
	}

}

abstract class MUnfollowedFactoryResultAbstract
{

	abstract public function create(): ApplicationForm;

}

final class MUnfollowedFactoryResult extends Control
{

	private MUnfollowedFactoryResultGenerated $generated;

	private MUnfollowedFactoryResultImplemented $implemented;

	private MUnfollowedFactoryResultAbstract $abstract;

	public function __construct(
		MUnfollowedFactoryResultGenerated $generated,
		MUnfollowedFactoryResultImplemented $implemented,
		MUnfollowedFactoryResultAbstract $abstract
	)
	{
		$this->generated = $generated;
		$this->implemented = $implemented;
		$this->abstract = $abstract;
	}

	public function read(): void
	{
		$form = $this->implemented->create();
		dumpType($form['name']); // => Nette\ComponentModel\IComponent
		dumpType($this->implemented->create()['name']); // => Nette\ComponentModel\IComponent
		$form = $this->abstract->create();
		dumpType($form['name']); // => Nette\ComponentModel\IComponent
		$form = $this->generated->create();
		dumpType($form['name']); // => *ERROR*
	}

}
