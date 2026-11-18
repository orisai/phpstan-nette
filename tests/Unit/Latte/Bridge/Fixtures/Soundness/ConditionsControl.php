<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ConditionsControl extends Control
{

	public bool $flag = false;

	public function renderElseif(): void
	{
		if ($this->first()) {
			$this->template->inIf = 1;
		} elseif ($this->second()) {
			$this->template->inElseif = 1;
		}

		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderMatch(): void
	{
		$value = match (true) {
			$this->flag => 1,
			$this->second() => 2,
			default => 3,
		};
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderSwitch(int $value): void
	{
		switch ($value) {
			case 1:
				break;
			case $this->second():
				break;
		}

		$this->template->render(__DIR__ . '/t.latte');
	}

	private function first(): bool
	{
		$this->template->first = 1;

		return true;
	}

	private function second(): bool
	{
		$this->template->second = 1;

		return true;
	}

}
