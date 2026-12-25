<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Model;

use Nette\Application\UI\Component as UiComponent;
use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use ReflectionClass;
use function in_array;
use function lcfirst;
use function strcasecmp;
use function strlen;
use function strncasecmp;
use function strpos;
use function substr;
use function ucfirst;

/**
 * What `Container::getComponent($name)` attaches to its receiver: a name the container does not hold yet is handed to
 * `createComponent()`, and a component coming back is added under it.
 */
final class ContainerLazyRead
{

	/** Why a multiplier may lack a child the analysis cannot tell of. */
	public const UNREAD_FACTORY = 'what the factory of the multiplier returns is not known';

	/**
	 * Nette's factory convention; `createComponent()` requires `ucfirst($name) !== $name`, so a capitalised name has no
	 * factory and a read of it never attaches.
	 */
	public const FACTORY_PREFIX = 'createComponent';

	/**
	 * The createComponent() bodies that dispatch on the convention alone; any other one (Multiplier, a replicator, an
	 * application's generic factory) decides itself what a name creates and is not read.
	 */
	public const CONVENTION_CLASSES = [Container::class, UiComponent::class];

	private const NAME_SEPARATOR = '-';

	private function __construct()
	{
	}

	public static function isLazyRead(string $method): bool
	{
		return $method === AttachmentTransitions::GET_COMPONENT;
	}

	public static function factoryMethodFor(string $childName): ?string
	{
		$ucname = ucfirst($childName);

		return $ucname === $childName ? null : self::FACTORY_PREFIX . $ucname;
	}

	/**
	 * The name a read resolves to the method, by the convention's own spelling; as PHP's method names ignore case, other
	 * spellings of the name resolve to it too.
	 */
	public static function childNameOfFactory(string $method): ?string
	{
		if (
			strlen($method) <= strlen(self::FACTORY_PREFIX)
			|| strncasecmp($method, self::FACTORY_PREFIX, strlen(self::FACTORY_PREFIX)) !== 0
		) {
			return null;
		}

		$childName = lcfirst(substr($method, strlen(self::FACTORY_PREFIX)));
		$factory = ComponentPath::isValidSegment($childName) ? self::factoryMethodFor($childName) : null;

		return $factory !== null && strcasecmp($factory, $method) === 0 ? $childName : null;
	}

	/**
	 * Whether a read of a child the receiver lacks runs its own createComponent() in place of Nette's.
	 *
	 * @param ReflectionClass<covariant object> $receiver
	 */
	public static function isCreationOverridden(ReflectionClass $receiver): bool
	{
		return $receiver->hasMethod('createComponent')
			&& !in_array(
				$receiver->getMethod('createComponent')->getDeclaringClass()->getName(),
				self::CONVENTION_CLASSES,
				true,
			);
	}

	/**
	 * @param ReflectionClass<covariant object> $receiver
	 * @return Certainty::HAPPENS|Certainty::NEVER|Certainty::UNKNOWN
	 */
	public static function factoryOf(ReflectionClass $receiver, string $childName): string
	{
		if (self::isCreationOverridden($receiver)) {
			return Certainty::UNKNOWN;
		}

		$factory = self::factoryMethodFor($childName);

		return $factory !== null && $receiver->hasMethod($factory) ? Certainty::HAPPENS : Certainty::NEVER;
	}

	/**
	 * The Certainty that a `getComponent()` call attaches a child named $childName to its receiver, given the child's
	 * presence and the receiver's factory; UNKNOWN for a name not read or joined by '-'.
	 */
	public static function attachesChild(?string $childName, string $childPresence, string $factory): string
	{
		if ($childName === null || strpos($childName, self::NAME_SEPARATOR) !== false) {
			return Certainty::UNKNOWN;
		}

		if ($childPresence === Certainty::HAPPENS || $factory === Certainty::NEVER) {
			return Certainty::NEVER;
		}

		if ($factory !== Certainty::HAPPENS) {
			return Certainty::UNKNOWN;
		}

		return $childPresence === Certainty::NEVER ? Certainty::HAPPENS : Certainty::MAYBE;
	}

	/**
	 * The Certainty that the receiver holds $childName once the read has run, as `isset($container[$childName])`
	 * answers; UNKNOWN for a name not read or joined by '-'.
	 *
	 * @return Certainty::HAPPENS|Certainty::MAYBE|Certainty::NEVER|Certainty::UNKNOWN
	 */
	public static function holdsChildAfterRead(?string $childName, string $childPresence, string $factory): string
	{
		if ($childName === null || strpos($childName, self::NAME_SEPARATOR) !== false) {
			return Certainty::UNKNOWN;
		}

		if ($childPresence === Certainty::HAPPENS || $factory === Certainty::HAPPENS) {
			return Certainty::HAPPENS;
		}

		if ($factory !== Certainty::NEVER) {
			return Certainty::MAYBE;
		}

		return $childPresence === Certainty::NEVER ? Certainty::NEVER : Certainty::MAYBE;
	}

}
