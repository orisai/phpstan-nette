<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/** A file named by a helper's own method, which the presenter also declares under the same name. */
final class HelperConventionPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$template = $this->template;
		assert($template instanceof Template);
		(new ConventionHelper())->apply($template);
	}

	protected function templatePath(): string
	{
		return __DIR__ . '/../App/discoveryBranch.latte';
	}

}
