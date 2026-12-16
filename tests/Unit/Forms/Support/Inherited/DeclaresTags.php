<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support\Inherited;

interface DeclaresTags
{

	/** @orisai-nette-form-disabler */
	public function disableFromInterface(): void;

	/** @orisai-nette-form-modifier required */
	public function makeRequired(): self;

}
