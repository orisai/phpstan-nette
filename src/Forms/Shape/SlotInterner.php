<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use Throwable;
use function serialize;

// Equal slots of the shapes of one answer as one instance, so the answer serialises each slot once and the shapes of a
// builder's read positions, each holding the slots added before it, grow the answer linearly.
final class SlotInterner
{

	/** @var array<string, ComponentSlot> */
	private array $slots = [];

	public function shape(FormShape $shape): FormShape
	{
		$slots = [];
		foreach ($shape->getSlots() as $name => $slot) {
			try {
				$key = serialize($slot);
			} catch (Throwable $e) {
				$slots[$name] = $slot;

				continue;
			}

			$slots[$name] = $this->slots[$key] ??= $slot;
		}

		$containers = [];
		foreach ($shape->getContainers() as $name => $container) {
			$containers[$name] = $this->shape($container);
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

}
