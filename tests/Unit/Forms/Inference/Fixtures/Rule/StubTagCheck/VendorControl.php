<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTagCheck;

use Nette\Application\UI\Template;
use Nette\Forms\Controls\TextInput;

class VendorControl extends TextInput
{

	public function optional(): void
	{
	}

	public function show(Template $template): void
	{
	}

	public function hide(string $template): void
	{
	}

}
