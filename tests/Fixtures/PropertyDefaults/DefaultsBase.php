<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults;

abstract class DefaultsBase
{

	protected const INHERITED = 'inherited';

	public string $fromParent = self::INHERITED . '!';

}
