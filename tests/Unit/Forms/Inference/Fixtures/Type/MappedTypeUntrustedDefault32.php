<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto;
use function PHPStan\Testing\assertType;

/**
 * nette/forms 3.2: getUntrustedValues() defaults $returnType to null, so the mapped type applies.
 */
final class MappedTypeUntrustedDefault32
{

	public function untrusted(): void
	{
		$form = new ApplicationForm();
		$form->setMappedType(Dto::class);
		$form->addText('name');
		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto', $form->getUntrustedValues());
	}

}
