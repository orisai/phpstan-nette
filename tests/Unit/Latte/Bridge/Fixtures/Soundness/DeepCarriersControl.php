<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class DeepCarriersControl extends Control
{

	/** @var mixed */
	public $kept;

	public function renderStoredShallow(): void
	{
		$this->kept = [[$this->template]];
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderStoredDeep(): void
	{
		$this->kept = [[[[[[[[[[[[$this->template]]]]]]]]]]]];
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderHandedDeep(bool $a): void
	{
		$this->kept->fill(
			$a ? ($a ? ($a ? ($a ? ($a ? ($a ? ($a ? ($a ? ($a ? ($a ? ($a ? $this->template : null) : null) : null)
				: null) : null) : null) : null) : null) : null) : null) : null,
		);
		$this->template->render(__DIR__ . '/t.latte');
	}

}
