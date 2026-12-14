<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

/**
 * The two property shapes the formula cannot turn into a name: a non-string default and a typed property without a
 * default, which reflection reads as null.
 */
final class DiscoveryPropertyNameControl extends FixturePropertyNameControlBase
{

	/** @var list<string> */
	protected $layoutNames = ['default'];

	protected ?string $layoutFile;

	public function render(): void
	{
		$this->createTemplate()->render();
	}

}
