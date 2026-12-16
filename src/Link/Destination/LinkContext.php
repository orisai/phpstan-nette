<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

/**
 * What creates a link: a presenter, another component (every destination is its signal) or LinkGenerator without a
 * component.
 */
final class LinkContext
{

	public const PRESENTER = 'presenter';

	public const COMPONENT = 'component';

	public const GENERATOR = 'generator';

	private function __construct()
	{
	}

}
