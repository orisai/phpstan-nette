<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

interface CheckedParentCatalog
{

	/** @orisai-nette-form-rule-cast parentRule int integer */
	public function inherited(): void;

}
