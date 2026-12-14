<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\RealAnalyse;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\FmFormLevelShapeControl;

/**
 * UnknownNameOnClosedShapeThroughWalk.php's form-level sibling. There the shape sits on a CONTAINER
 * one hop in; here it sits on the form itself, which is the receiver every template writes as
 * {var $form = $control['form']}. The absence of a name the shape lacks is reported once per
 * mistake, and no member access below is reported again as an undefined method, property or
 * offset on an IComponent.
 * None of the reports is a cascade message.
 */
final class UnknownNameOnFormLevelShape
{

	public function go(FmFormLevelShapeControl $control): void
	{
		$control['form']['nope']->getValue();
		$control['form']['nope']->control;
		$control['form']['nope']['deeper'];
	}

}
