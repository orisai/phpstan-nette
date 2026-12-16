<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\GenericRender;

use Nette\Application\UI\Template;

/**
 * pass() renders the template its interface names, under another name; relay() drops it; the own tag of show() renders
 * another parameter only; display() adds a tag its interface method lacks.
 */
final class Renderer implements Renders
{

	/** @orisai-nette-latte-generic-render $other */
	public function show(Template $shown, Template $other): void
	{
		$shown->render();
		$other->render();
	}

	public function relay(Template $template): void
	{
	}

	public function pass(Template $passed): void
	{
		$passed->render();
	}

	/** @orisai-nette-latte-generic-render $displayed */
	public function display(Template $displayed): void
	{
		$displayed->render();
	}

}
