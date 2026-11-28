<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Forms\Form;

final class TracedGrowth extends Control
{

	private bool $flag = false;

	protected function createComponentBranches(): Form
	{
		$form = new Form();
		$control = $form->addText('name');
		$control->setValue('a');
		$control->setValue(1);
		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		if ($this->flag) {
			$control->setDisabled();
		}

		return $form;
	}

}
