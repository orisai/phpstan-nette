<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use function dirname;

final class ScopeTagPathClosedProjectTest extends ScopeTagPathCase
{

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-access-tags-closed.neon'];
	}

}
