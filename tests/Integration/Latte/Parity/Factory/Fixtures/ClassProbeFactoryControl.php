<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use Nette\Application\UI\TemplateFactory;

final class ClassProbeFactoryControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	protected function createTemplate(?string $class = null): Template
	{
		return $this->factory->createTemplate($this, ClassProbeTemplate::class);
	}

}
