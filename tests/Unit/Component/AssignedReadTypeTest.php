<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use PHPStan\Rules\Debug\DumpTypeRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

/**
 * A variable has the type the read assigned to it has where it is asked for directly.
 *
 * @extends RuleTestCase<DumpTypeRule>
 */
final class AssignedReadTypeTest extends RuleTestCase
{

	use VersionGroupGate;

	protected function getRule(): Rule
	{
		return new DumpTypeRule(self::createReflectionProvider());
	}

	public function testReads(): void
	{
		$this->analyse([dirname(__DIR__, 2) . '/Doubles/Component/ReadTwice/ReadingControl.php'], [
			['Dumped type: Nette\Application\UI\Form{}', 21],
			['Dumped type: Nette\Application\UI\Form|null', 23],
			["Dumped type: 'may be missing'", 25],
		]);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/extension.neon'];
	}

}
