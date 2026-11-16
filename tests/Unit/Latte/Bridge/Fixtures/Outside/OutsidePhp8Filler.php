<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Bridges\ApplicationLatte\Template;

final class OutsidePhp8Filler
{

	public function __construct(private string $value)
	{
	}

	public function fill(Template $template): static
	{
		$template->fromPhp8Vendor = match ($this->value) {
			'x' => 1,
			default => 2,
		};

		return $this;
	}

}
