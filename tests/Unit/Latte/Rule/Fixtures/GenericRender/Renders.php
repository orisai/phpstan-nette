<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\GenericRender;

use Nette\Application\UI\Template;

interface Renders
{

	/** @orisai-nette-latte-generic-render $template */
	public function show(Template $template, Template $other): void;

	/** @orisai-nette-latte-generic-render $template */
	public function relay(Template $template): void;

	/** @orisai-nette-latte-generic-render $template */
	public function pass(Template $template): void;

	public function display(Template $template): void;

}
