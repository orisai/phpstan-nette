<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\Template as LatteTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\FollowedGridReplica;

final class FollowedGridControl extends FollowedGridReplica
{

	protected function createTemplate(?string $class = null): Template
	{
		/** @var LatteTemplate $template */
		$template = parent::createTemplate();
		$template->addFilter('cell', 'strtoupper');

		return $template;
	}

}
