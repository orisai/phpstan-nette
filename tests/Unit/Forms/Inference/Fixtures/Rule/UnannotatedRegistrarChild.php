<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

/**
 * A trait method another trait's one replaces is no method of the class.
 */
final class UnannotatedRegistrarChild extends RawForm
{

	use UnannotatedRegistrarTrait, UnannotatedRegistrarOtherTrait {
		UnannotatedRegistrarOtherTrait::addShared insteadof UnannotatedRegistrarTrait;
	}

}
