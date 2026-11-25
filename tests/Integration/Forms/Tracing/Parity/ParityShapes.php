<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\Type\VerbosityLevel;
use function count;
use function json_encode;
use function sort;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

// A form shape as one line of JSON for FormShapeParityTest: its class, the reasons it is open, its mapped type, and per
// child what the shape says of it - a control's value types, presence and flags, a value-less child's class, a nested
// container or a replicator's row and own children in full.
final class ParityShapes
{

	public static function describe(FormShape $shape): string
	{
		return json_encode(self::of($shape), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function of(FormShape $shape): array
	{
		$level = VerbosityLevel::precise();
		$reasons = $shape->getUnknown()->getReasons();
		sort($reasons);
		$nameReasons = $shape->getUnknown()->getNameReasons();
		sort($nameReasons);
		$slots = [];
		foreach ($shape->getSlots() as $name => $slot) {
			$slots[$name] = [
				'value' => $slot->isTypeOpaque() ? '*' : $slot->getValueType()->describe($level),
				'validated' => $slot->isTypeOpaque() ? '*' : $slot->getValidatedValueType()->describe($level),
				'presence' => $slot->getPresence(),
				'flags' => ($slot->isRequired() ? 'R' : '') . ($slot->isNullable() ? 'N' : '') . 'o' . $slot->getOmission()
					. (count($slot->getScopedOutBy()) > 0 ? 's' . count($slot->getScopedOutBy()) : ''),
				'class' => $slot->getControlClasses() ?? [],
			];
		}

		$types = [];
		foreach ($shape->getComponentTypes() as $name => $class) {
			$types[$name] = $class . '/' . $shape->componentTypePresence($name);
		}

		$containers = [];
		foreach ($shape->getContainers() as $name => $container) {
			$containers[$name] = ['presence' => $shape->getContainerPresence()[$name] ?? 'happens', 'shape' => self::of(
				$container,
			)];
		}

		$replicators = [];
		foreach ($shape->getReplicators() as $name => $replicator) {
			$replicators[$name] = [
				'presence' => $shape->getReplicatorPresence()[$name] ?? 'happens',
				'row' => self::of($replicator->getInner()),
				'own' => self::of($replicator->getOwn()),
			];
		}

		return [
			'class' => $shape->getClassName(),
			'open' => $reasons,
			'openNames' => $nameReasons,
			'mapped' => $shape->getMappedType(),
			'slots' => $slots,
			'types' => $types,
			'containers' => $containers,
			'replicators' => $replicators,
		];
	}

}
