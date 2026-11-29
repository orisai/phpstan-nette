<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\SlotInterner;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use PHPStan\Type\StringType;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function spl_object_id;

// The shapes of a builder's n read positions, the k-th holding the k slots added before it, keep n slot instances, not
// n·(n+1)/2: an answer serialising them grows linearly in its slots.
final class SlotInternerTest extends BaseTestCase
{

	public function testEqualSlotsOfAnAnswerAreOneInstance(): void
	{
		$interner = new SlotInterner();
		$shapes = [];
		for ($k = 1; $k <= 200; $k++) {
			$container = new FormShape(null, self::slots($k), [], [], new UnknownInfo(), []);
			$shape = new FormShape('App\Form', self::slots($k), ['inner' => $container], [], new UnknownInfo(), []);
			$interned = $interner->shape($shape);
			self::assertEquals($shape, $interned);
			$shapes[] = $interned;
		}

		$instances = [];
		foreach ($shapes as $shape) {
			foreach ([$shape, $shape->getContainers()['inner']] as $part) {
				foreach ($part->getSlots() as $slot) {
					$instances[spl_object_id($slot)] = true;
				}
			}
		}

		self::assertCount(200, $instances);
	}

	/**
	 * @return array<string, ComponentSlot>
	 */
	private static function slots(int $count): array
	{
		$slots = [];
		for ($i = 0; $i < $count; $i++) {
			$slots['c' . $i] = new ComponentSlot('c' . $i, new StringType(), Certainty::HAPPENS, [], TextInput::class);
		}

		return $slots;
	}

}
