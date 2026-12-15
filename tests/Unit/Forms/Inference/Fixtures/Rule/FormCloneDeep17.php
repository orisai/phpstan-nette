<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

/**
 * A clone chain deeper than the analysis follows.
 */
class FormCloneDeep1 extends Form
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep2 extends FormCloneDeep1
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep3 extends FormCloneDeep2
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep4 extends FormCloneDeep3
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep5 extends FormCloneDeep4
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep6 extends FormCloneDeep5
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep7 extends FormCloneDeep6
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep8 extends FormCloneDeep7
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep9 extends FormCloneDeep8
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep10 extends FormCloneDeep9
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep11 extends FormCloneDeep10
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep12 extends FormCloneDeep11
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep13 extends FormCloneDeep12
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep14 extends FormCloneDeep13
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep15 extends FormCloneDeep14
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep16 extends FormCloneDeep15
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep17 extends FormCloneDeep16
{

	public function __clone()
	{
		parent::__clone();
	}

}
