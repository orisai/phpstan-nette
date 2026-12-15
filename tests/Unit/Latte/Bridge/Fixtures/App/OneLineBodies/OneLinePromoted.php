<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Bridges\ApplicationLatte\Template;

final class OneLinePromoted
{

	public function show(): void
	{
		$this->template->setFile(__DIR__ . '/empty.latte');
		$this->template->render();
	}

	public function __construct(private Template $template) {} } final class OneLinePromotedDecoy { public function __construct(Template $template) {} }
