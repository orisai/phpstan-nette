<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use LogicException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

/**
 * Two actions writing into a form of a component whose factory tells only the abstract base.
 */
final class ListPresenter extends Presenter
{

	/** @persistent */
	public string $kind = '1';

	public function actionEdit(int $id): void
	{
		$this['list']['form']['owner']->setItems([$id => 'owner']);
		$this->fill($this['list']['form'], ['name' => 'edited']);
	}

	public function actionCopy(int $id): void
	{
		$this['list']['form']['owner']->setItems([$id => 'copied']);
		$this['list']['form']['state']->setItems(['new' => 'new']);
		$this->fill($this['list']['form'], ['name' => 'copied']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function fill(Form $form, array $defaults): void
	{
		if ($this->getParameter('f1') !== null) {
			$defaults['name'] = 'f1';
			$control1 = $form['owner'];
		} else {
			$control1 = $form['state'];
		}

		$control1->setItems(['s1' => 's1']);
		if ($this->getParameter('f2') !== null) {
			$defaults['name'] = 'f2';
			$control2 = $form['owner'];
		} else {
			$control2 = $form['state'];
		}

		$control2->setItems(['s2' => 's2']);
		if ($this->getParameter('f3') !== null) {
			$defaults['name'] = 'f3';
			$control3 = $form['owner'];
		} else {
			$control3 = $form['state'];
		}

		$control3->setItems(['s3' => 's3']);
		if ($this->getParameter('f4') !== null) {
			$defaults['name'] = 'f4';
			$control4 = $form['owner'];
		} else {
			$control4 = $form['state'];
		}

		$control4->setItems(['s4' => 's4']);
		if ($this->getParameter('f5') !== null) {
			$defaults['name'] = 'f5';
			$control5 = $form['owner'];
		} else {
			$control5 = $form['state'];
		}

		$control5->setItems(['s5' => 's5']);
		$this->describe1($form, $defaults);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe1(Form $form, array $defaults): void
	{
		$this->describe2($form, $defaults);
		$this->describe2($form, ['name' => 'described1']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe2(Form $form, array $defaults): void
	{
		$this->describe3($form, $defaults);
		$this->describe3($form, ['name' => 'described2']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe3(Form $form, array $defaults): void
	{
		$this->describe4($form, $defaults);
		$this->describe4($form, ['name' => 'described3']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe4(Form $form, array $defaults): void
	{
		$this->describe5($form, $defaults);
		$this->describe5($form, ['name' => 'described4']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe5(Form $form, array $defaults): void
	{
		$this->describe6($form, $defaults);
		$this->describe6($form, ['name' => 'described5']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe6(Form $form, array $defaults): void
	{
		$this->describe7($form, $defaults);
		$this->describe7($form, ['name' => 'described6']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe7(Form $form, array $defaults): void
	{
		$this->describe8($form, $defaults);
		$this->describe8($form, ['name' => 'described7']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe8(Form $form, array $defaults): void
	{
		$this->describe9($form, $defaults);
		$this->describe9($form, ['name' => 'described8']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe9(Form $form, array $defaults): void
	{
		$this->describe10($form, $defaults);
		$this->describe10($form, ['name' => 'described9']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe10(Form $form, array $defaults): void
	{
		$this->describe11($form, $defaults);
		$this->describe11($form, ['name' => 'described10']);
	}

	/**
	 * @param array<string, string> $defaults
	 */
	private function describe11(Form $form, array $defaults): void
	{
		$form->setDefaults($defaults);
	}

	protected function createComponentList(): ListControl
	{
		switch ($this->kind) {
			case '1':
				return new List1Control();
			case '2':
				return new List2Control();
			case '3':
				return new List3Control();
			case '4':
				return new List4Control();
			case '5':
				return new List5Control();
			case '6':
				return new List6Control();
			case '7':
				return new List7Control();
			case '8':
				return new List8Control();
			case '9':
				return new List9Control();
			case '10':
				return new List10Control();
			case '11':
				return new List11Control();
			case '12':
				return new List12Control();
			case '13':
				return new List13Control();
			case '14':
				return new List14Control();
			case '15':
				return new List15Control();
			case '16':
				return new List16Control();
			case '17':
				return new List17Control();
			case '18':
				return new List18Control();
			case '19':
				return new List19Control();
			case '20':
				return new List20Control();
			case '21':
				return new List21Control();
			case '22':
				return new List22Control();
			case '23':
				return new List23Control();
			case '24':
				return new List24Control();
			default:
				throw new LogicException();
		}
	}

}
