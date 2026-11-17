<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;

trait PrecisionDescriptionTrait
{

	public function formatDescription(string $description): string
	{
		return $description;
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->addFilter('formatDescription', [$this, 'formatDescription']);

		return $template;
	}

}
