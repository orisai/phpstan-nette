<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Bridges\ApplicationLatte\Template;

/**
 * A createTemplate() override in a trait: the walk answers for it as for a class, and the class-kind gate keeps it out
 * of the index.
 */
trait DiscoveryStoreRenderingTrait
{

	protected function createTemplate(?string $class = null): Template
	{
		/** @var Template $template */
		$template = parent::createTemplate();
		$template->addFilter('fixtureOnly', static fn (string $value): string => $value);

		return $template;
	}

}
