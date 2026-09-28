<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

// A class that instantiates a control reaches into its form and adds a field. The access root is a
// local, so no syntax names the owner - every component called supplierForm is a candidate.
final class OutsideMutator
{

	public function createComponentMemberAdd(): ExternallyMutatedRenderer
	{
		$control = new ExternallyMutatedRenderer();
		$control['supplierForm']->addHidden('user_supplier_id');

		return $control;
	}

}
