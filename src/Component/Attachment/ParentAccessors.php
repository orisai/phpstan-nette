<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Attachment;

use Nette\Application\UI\Component as UiComponent;
use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\Component;
use Nette\Forms\Container as FormsContainer;
use Nette\Forms\Controls\BaseControl;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;

/**
 * The methods that reach `Component::lookup()` and let it throw on a component with no parent, by declaring class, and
 * the argument at each call site that decides whether they do.
 */
final class ParentAccessors
{

	public const LOOKUP = 'lookup';

	public const LOOKUP_PATH = 'lookupPath';

	public const GET_FORM = 'getForm';

	public const GET_PRESENTER = 'getPresenter';

	public const GET_UNIQUE_ID = 'getUniqueId';

	/**
	 * method => declaring class => the argument index carrying $throw, or null when the method takes
	 * no $throw and always throws on a detached receiver.
	 */
	private const THROW_ARGUMENT = [
		self::LOOKUP => [Component::class => 1],
		self::LOOKUP_PATH => [Component::class => 1],
		self::GET_FORM => [
			BaseControl::class => 0,
			FormsContainer::class => 0,
		],
		self::GET_PRESENTER => [
			UiComponent::class => 0,
			UiForm::class => 0,
		],
		self::GET_UNIQUE_ID => [UiComponent::class => null],
	];

	/**
	 * Methods that throw on a detached component because they call an accessor of the table above: method => declaring
	 * class => that accessor. Whether they throw is the accessor's answer for the receiver (a presenter answers itself).
	 */
	private const THROUGH_ACCESSOR = [
		'link' => [UiComponent::class => self::GET_PRESENTER],
		'isLinkCurrent' => [UiComponent::class => self::GET_PRESENTER],
		'redirect' => [UiComponent::class => self::GET_PRESENTER],
		'redirectPermanent' => [UiComponent::class => self::GET_PRESENTER],
		'getParameterId' => [UiComponent::class => self::GET_UNIQUE_ID],
		'flashMessage' => [UiControl::class => self::GET_PRESENTER],
		'getSnippetId' => [UiControl::class => self::GET_UNIQUE_ID],
	];

	/** The spelling of the same question that answers null instead of throwing; `getUniqueId()` has none. */
	private const NO_THROW_SPELLING = [
		self::LOOKUP => 'lookup($type, false)',
		self::LOOKUP_PATH => 'lookupPath($type, false)',
		self::GET_FORM => 'getForm(false)',
		self::GET_PRESENTER => 'getPresenterIfExists()',
		self::GET_UNIQUE_ID => null,
	];

	private function __construct()
	{
	}

	/**
	 * The methods of both tables, as a lookup set: a body spelling none of them gives no report.
	 *
	 * @return array<string, true>
	 */
	public static function methodNames(): array
	{
		return array_fill_keys([...array_keys(self::THROW_ARGUMENT), ...array_keys(self::THROUGH_ACCESSOR)], true);
	}

	public static function isThrowingAccessor(string $declaringClass, string $method): bool
	{
		return isset(self::THROW_ARGUMENT[$method])
			&& array_key_exists($declaringClass, self::THROW_ARGUMENT[$method]);
	}

	/**
	 * Ask isThrowingAccessor() first: a pair this does not know answers null too.
	 *
	 * @return int|null the argument index of `$throw`, null where the method takes none and always throws on a detached
	 *   receiver
	 */
	public static function throwArgument(string $declaringClass, string $method): ?int
	{
		return self::THROW_ARGUMENT[$method][$declaringClass] ?? null;
	}

	/**
	 * @return string|null the accessor a method of THROUGH_ACCESSOR calls, null for any other method
	 */
	public static function throughAccessor(string $declaringClass, string $method): ?string
	{
		return self::THROUGH_ACCESSOR[$method][$declaringClass] ?? null;
	}

	/**
	 * THROUGH_ACCESSOR, flattened.
	 *
	 * @return list<array{class-string, string, string}> declaring class, method, accessor
	 */
	public static function allThroughAccessor(): array
	{
		$entries = [];
		foreach (self::THROUGH_ACCESSOR as $method => $classes) {
			foreach ($classes as $class => $accessor) {
				$entries[] = [$class, $method, $accessor];
			}
		}

		return $entries;
	}

	public static function noThrowSpelling(string $method): ?string
	{
		return self::NO_THROW_SPELLING[$method] ?? null;
	}

	/**
	 * THROW_ARGUMENT, flattened.
	 *
	 * @return list<array{string, string, int|null}> declaring class, method, $throw argument index
	 */
	public static function all(): array
	{
		$entries = [];
		foreach (self::THROW_ARGUMENT as $method => $classes) {
			foreach ($classes as $class => $throwArgument) {
				$entries[] = [$class, $method, $throwArgument];
			}
		}

		return $entries;
	}

}
