<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Fixtures;

interface NarrowingTemplateFormFactory
{

	public function create(): NarrowingTemplateForm;

}
