<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Bridges\ApplicationLatte\Template;

final class StringableHolder
{

	private Template $template;

	public function __construct(Template $template)
	{
		$this->template = $template;
	}

	public function __toString(): string
	{
		$this->template->stringified = 1;

		return '';
	}

}
