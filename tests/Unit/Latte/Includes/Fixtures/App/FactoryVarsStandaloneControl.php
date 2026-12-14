<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\TemplateFactory;

/**
 * A component whose createTemplate() override bypasses the vendor body: the factory gets no control, and both variables
 * keep the implicit null of their untyped properties.
 *
 * @property-read DefaultTemplate $template
 */
final class FactoryVarsStandaloneControl extends Control
{

	private TemplateFactory $templateFactory;

	public function __construct(TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	protected function createTemplate(?string $class = null): Template
	{
		return $this->templateFactory->createTemplate();
	}

}
