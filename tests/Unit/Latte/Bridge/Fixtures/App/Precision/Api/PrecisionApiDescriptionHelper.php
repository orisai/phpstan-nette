<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use Nette\Bridges\ApplicationLatte\Template;

trait PrecisionApiDescriptionHelper
{

	public function formatDescription(string $description): string
	{
		return $description;
	}

	protected function createTemplate(?string $class = null): \Nette\Application\UI\Template
	{
		/** @var Template $template */
		$template = parent::createTemplate();
		$template->addFilter('formatDescription', [$this, 'formatDescription']);

		return $template;
	}

}
