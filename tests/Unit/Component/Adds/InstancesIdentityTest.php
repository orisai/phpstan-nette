<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ComponentAdd;
use OriPhpstan\Nette\Component\Adds\Instances;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\FreedIds;
use function gc_collect_cycles;
use function spl_object_id;

// The facts are decoded again where they are asked about, so a fact freed after its answer gives its id to one decoded
// later: each fact is answered for itself.
final class InstancesIdentityTest extends BaseTestCase
{

	public function testAFactTakingTheIdOfAFreedOneIsAnsweredForItself(): void
	{
		$instances = new Instances(true, [], [], [], ['first' => [['never' => true], ['first']]]);

		$probe = static fn (): ComponentAdd => self::add('Second', 'run', [['child', 'other']]);
		$freed = self::add('First', 'never', []);
		$id = spl_object_id($freed);
		self::assertFalse($instances->happens($freed));
		self::assertFalse($instances->elsewhere($freed, 'mine', ['root']));
		unset($freed);
		gc_collect_cycles();

		$taken = FreedIds::takenBy($id, $probe);
		self::assertNotNull($taken);
		self::assertTrue($instances->happens($taken));
		self::assertTrue($instances->elsewhere($taken, 'mine', ['root']));
	}

	/**
	 * @param list<list<string>> $origins
	 */
	private static function add(string $class, string $member, array $origins): ComponentAdd
	{
		return ComponentAdd::fromArray('', [ComponentAdd::ADD, $class, $member, $origins, [], [], 0, [], null, []]);
	}

}
