<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

/**
 * Overrides the inherited name property to null, so the name derives from its directory basename, not its class name.
 */
final class DiscoveryPropertyNameNullControl extends FixturePropertyNameControlBase
{

	/** @var string|null */
	protected $layout = null;

	public function render(): void
	{
		$this->createTemplate()->render();
	}

}
