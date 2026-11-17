<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class PrecisionTraitAliasControl extends Control
{

	use PrecisionOtherFill, PrecisionAliasedFill {
		PrecisionAliasedFill::fill insteadof PrecisionOtherFill;
		PrecisionOtherFill::fill as otherFill;
		PrecisionAliasedFill::fill as protected hiddenFill;
		stamp as stampAliased;
	}
	use PrecisionNestedFill;

	public function render(): void
	{
		$this->hiddenFill();
		$this->otherFill();
		$this->nestedDeep();
		self::stampAliased($this->template);
		$this->template->render(__DIR__ . '/aliases.latte');
	}

}
