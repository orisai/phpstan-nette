<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class StressPresenter extends Presenter
{

	private int $level = 0;

	public function actionA01(): void
	{
		$this->template->action1 = 1;
		$this->template->addFilter('action1', 'strtoupper');
		if ($this->level > 1) {
			$this->template->deep1 = 'x';
		}
	}

	public function actionA02(): void
	{
		$this->template->action2 = 2;
		$this->template->addFilter('action2', 'strtoupper');
		if ($this->level > 2) {
			$this->template->deep2 = 'x';
		}
	}

	public function actionA03(): void
	{
		$this->template->action3 = 3;
		$this->template->addFilter('action3', 'strtoupper');
		if ($this->level > 3) {
			$this->template->deep3 = 'x';
		}
	}

	public function actionA04(): void
	{
		$this->template->action4 = 4;
		$this->template->addFilter('action4', 'strtoupper');
		if ($this->level > 4) {
			$this->template->deep4 = 'x';
		}
	}

	public function actionA05(): void
	{
		$this->template->action5 = 5;
		$this->template->addFilter('action5', 'strtoupper');
		if ($this->level > 5) {
			$this->template->deep5 = 'x';
		}
	}

	public function actionA06(): void
	{
		$this->template->action6 = 6;
		$this->template->addFilter('action6', 'strtoupper');
		if ($this->level > 6) {
			$this->template->deep6 = 'x';
		}
	}

	public function actionA07(): void
	{
		$this->template->action7 = 7;
		$this->template->addFilter('action7', 'strtoupper');
		if ($this->level > 7) {
			$this->template->deep7 = 'x';
		}
	}

	public function actionA08(): void
	{
		$this->template->action8 = 8;
		$this->template->addFilter('action8', 'strtoupper');
		if ($this->level > 8) {
			$this->template->deep8 = 'x';
		}
	}

	public function actionA09(): void
	{
		$this->template->action9 = 9;
		$this->template->addFilter('action9', 'strtoupper');
		if ($this->level > 9) {
			$this->template->deep9 = 'x';
		}
	}

	public function actionA10(): void
	{
		$this->template->action10 = 10;
		$this->template->addFilter('action10', 'strtoupper');
		if ($this->level > 10) {
			$this->template->deep10 = 'x';
		}
	}

	public function actionA11(): void
	{
		$this->template->action11 = 11;
		$this->template->addFilter('action11', 'strtoupper');
		if ($this->level > 11) {
			$this->template->deep11 = 'x';
		}
	}

	public function actionA12(): void
	{
		$this->template->action12 = 12;
		$this->template->addFilter('action12', 'strtoupper');
		if ($this->level > 12) {
			$this->template->deep12 = 'x';
		}
	}

	public function actionA13(): void
	{
		$this->template->action13 = 13;
		$this->template->addFilter('action13', 'strtoupper');
		if ($this->level > 13) {
			$this->template->deep13 = 'x';
		}
	}

	public function actionA14(): void
	{
		$this->template->action14 = 14;
		$this->template->addFilter('action14', 'strtoupper');
		if ($this->level > 14) {
			$this->template->deep14 = 'x';
		}
	}

	public function actionA15(): void
	{
		$this->template->action15 = 15;
		$this->template->addFilter('action15', 'strtoupper');
		if ($this->level > 15) {
			$this->template->deep15 = 'x';
		}
	}

	public function actionA16(): void
	{
		$this->template->action16 = 16;
		$this->template->addFilter('action16', 'strtoupper');
		if ($this->level > 16) {
			$this->template->deep16 = 'x';
		}
	}

	public function actionA17(): void
	{
		$this->template->action17 = 17;
		$this->template->addFilter('action17', 'strtoupper');
		if ($this->level > 17) {
			$this->template->deep17 = 'x';
		}
	}

	public function actionA18(): void
	{
		$this->template->action18 = 18;
		$this->template->addFilter('action18', 'strtoupper');
		if ($this->level > 18) {
			$this->template->deep18 = 'x';
		}
	}

	public function actionA19(): void
	{
		$this->template->action19 = 19;
		$this->template->addFilter('action19', 'strtoupper');
		if ($this->level > 19) {
			$this->template->deep19 = 'x';
		}
	}

	public function actionA20(): void
	{
		$this->template->action20 = 20;
		$this->template->addFilter('action20', 'strtoupper');
		if ($this->level > 20) {
			$this->template->deep20 = 'x';
		}
	}

	public function actionA21(): void
	{
		$this->template->action21 = 21;
		$this->template->addFilter('action21', 'strtoupper');
		if ($this->level > 21) {
			$this->template->deep21 = 'x';
		}
	}

	public function actionA22(): void
	{
		$this->template->action22 = 22;
		$this->template->addFilter('action22', 'strtoupper');
		if ($this->level > 22) {
			$this->template->deep22 = 'x';
		}
	}

	public function actionA23(): void
	{
		$this->template->action23 = 23;
		$this->template->addFilter('action23', 'strtoupper');
		if ($this->level > 23) {
			$this->template->deep23 = 'x';
		}
	}

	public function actionA24(): void
	{
		$this->template->action24 = 24;
		$this->template->addFilter('action24', 'strtoupper');
		if ($this->level > 24) {
			$this->template->deep24 = 'x';
		}
	}

	public function actionA25(): void
	{
		$this->template->action25 = 25;
		$this->template->addFilter('action25', 'strtoupper');
		if ($this->level > 25) {
			$this->template->deep25 = 'x';
		}
	}

	public function actionA26(): void
	{
		$this->template->action26 = 26;
		$this->template->addFilter('action26', 'strtoupper');
		if ($this->level > 26) {
			$this->template->deep26 = 'x';
		}
	}

	public function actionA27(): void
	{
		$this->template->action27 = 27;
		$this->template->addFilter('action27', 'strtoupper');
		if ($this->level > 27) {
			$this->template->deep27 = 'x';
		}
	}

	public function actionA28(): void
	{
		$this->template->action28 = 28;
		$this->template->addFilter('action28', 'strtoupper');
		if ($this->level > 28) {
			$this->template->deep28 = 'x';
		}
	}

	public function actionA29(): void
	{
		$this->template->action29 = 29;
		$this->template->addFilter('action29', 'strtoupper');
		if ($this->level > 29) {
			$this->template->deep29 = 'x';
		}
	}

	public function actionA30(): void
	{
		$this->template->action30 = 30;
		$this->template->addFilter('action30', 'strtoupper');
		if ($this->level > 30) {
			$this->template->deep30 = 'x';
		}
	}

	public function actionA31(): void
	{
		$this->template->action31 = 31;
		$this->template->addFilter('action31', 'strtoupper');
		if ($this->level > 31) {
			$this->template->deep31 = 'x';
		}
	}

	public function actionA32(): void
	{
		$this->template->action32 = 32;
		$this->template->addFilter('action32', 'strtoupper');
		if ($this->level > 32) {
			$this->template->deep32 = 'x';
		}
	}

	public function actionA33(): void
	{
		$this->template->action33 = 33;
		$this->template->addFilter('action33', 'strtoupper');
		if ($this->level > 33) {
			$this->template->deep33 = 'x';
		}
	}

	public function actionA34(): void
	{
		$this->template->action34 = 34;
		$this->template->addFilter('action34', 'strtoupper');
		if ($this->level > 34) {
			$this->template->deep34 = 'x';
		}
	}

	public function actionA35(): void
	{
		$this->template->action35 = 35;
		$this->template->addFilter('action35', 'strtoupper');
		if ($this->level > 35) {
			$this->template->deep35 = 'x';
		}
	}

	public function actionA36(): void
	{
		$this->template->action36 = 36;
		$this->template->addFilter('action36', 'strtoupper');
		if ($this->level > 36) {
			$this->template->deep36 = 'x';
		}
	}

	public function actionA37(): void
	{
		$this->template->action37 = 37;
		$this->template->addFilter('action37', 'strtoupper');
		if ($this->level > 37) {
			$this->template->deep37 = 'x';
		}
	}

	public function actionA38(): void
	{
		$this->template->action38 = 38;
		$this->template->addFilter('action38', 'strtoupper');
		if ($this->level > 38) {
			$this->template->deep38 = 'x';
		}
	}

	public function actionA39(): void
	{
		$this->template->action39 = 39;
		$this->template->addFilter('action39', 'strtoupper');
		if ($this->level > 39) {
			$this->template->deep39 = 'x';
		}
	}

	public function actionA40(): void
	{
		$this->template->action40 = 40;
		$this->template->addFilter('action40', 'strtoupper');
		if ($this->level > 40) {
			$this->template->deep40 = 'x';
		}
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		if ($this->level > 1) {
			$this->template->shared1 = 1;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared1', 'strtoupper');
		}

		if ($this->level > 2) {
			$this->template->shared2 = 2;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared2', 'strtoupper');
		}

		if ($this->level > 3) {
			$this->template->shared3 = 3;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared3', 'strtoupper');
		}

		if ($this->level > 4) {
			$this->template->shared4 = 4;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared4', 'strtoupper');
		}

		if ($this->level > 5) {
			$this->template->shared5 = 5;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared5', 'strtoupper');
		}

		if ($this->level > 6) {
			$this->template->shared6 = 6;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared6', 'strtoupper');
		}

		if ($this->level > 7) {
			$this->template->shared7 = 7;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared7', 'strtoupper');
		}

		if ($this->level > 8) {
			$this->template->shared8 = 8;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared8', 'strtoupper');
		}

		if ($this->level > 9) {
			$this->template->shared9 = 9;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared9', 'strtoupper');
		}

		if ($this->level > 10) {
			$this->template->shared10 = 10;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared10', 'strtoupper');
		}

		if ($this->level > 11) {
			$this->template->shared11 = 11;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared11', 'strtoupper');
		}

		if ($this->level > 12) {
			$this->template->shared12 = 12;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared12', 'strtoupper');
		}

		if ($this->level > 13) {
			$this->template->shared13 = 13;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared13', 'strtoupper');
		}

		if ($this->level > 14) {
			$this->template->shared14 = 14;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared14', 'strtoupper');
		}

		if ($this->level > 15) {
			$this->template->shared15 = 15;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared15', 'strtoupper');
		}

		if ($this->level > 16) {
			$this->template->shared16 = 16;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared16', 'strtoupper');
		}

		if ($this->level > 17) {
			$this->template->shared17 = 17;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared17', 'strtoupper');
		}

		if ($this->level > 18) {
			$this->template->shared18 = 18;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared18', 'strtoupper');
		}

		if ($this->level > 19) {
			$this->template->shared19 = 19;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared19', 'strtoupper');
		}

		if ($this->level > 20) {
			$this->template->shared20 = 20;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared20', 'strtoupper');
		}

		if ($this->level > 21) {
			$this->template->shared21 = 21;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared21', 'strtoupper');
		}

		if ($this->level > 22) {
			$this->template->shared22 = 22;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared22', 'strtoupper');
		}

		if ($this->level > 23) {
			$this->template->shared23 = 23;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared23', 'strtoupper');
		}

		if ($this->level > 24) {
			$this->template->shared24 = 24;
			$this->template->shared = $this->level;
			$this->template->addFilter('shared24', 'strtoupper');
		}

		$this->template->always = true;
	}

}
