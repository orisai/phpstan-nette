<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\CloneTyped;

/**
 * @orisai-nette-component-scope anyone any
 */
final class SkippingConstructor extends ConstructingOpen
{

	public function __construct()
	{
		// the parent's constructor, attaching the form, does not run
	}

}
