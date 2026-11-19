<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Dto;
use function PHPStan\Testing\assertType;

/**
 * nette/forms 3.1: getUntrustedValues() defaults $returnType to ArrayHash, so the mapped type is not applied.
 */
final class MappedTypeUntrustedDefault31
{

	public function untrusted(): void
	{
		$form = new ApplicationForm();
		$form->setMappedType(Dto::class);
		$form->addText('name');
		assertType('Nette\Utils\ArrayHash{name: string}', $form->getUntrustedValues());
	}

}
