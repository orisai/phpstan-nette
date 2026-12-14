<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\TemplateFactory;

/**
 * The standalone factory call through the UI\TemplateFactory interface instead of the bridge implementation.
 */
final class ControlArgumentStandaloneFactory
{

	private TemplateFactory $templateFactory;

	public function __construct(TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function build(): void
	{
		$this->templateFactory->createTemplate();
	}

}
