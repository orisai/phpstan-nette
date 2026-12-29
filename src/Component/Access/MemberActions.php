<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use function in_array;
use function preg_match;

/**
 * What a method or property of the component model and of Nette's forms does with what is inside its object.
 */
final class MemberActions
{

	private const METHODS = [
		'addcomponent' => Action::ADD,
		'addcondition' => Action::CHANGE,
		'addconditionon' => Action::CHANGE,
		'addfilter' => Action::CHANGE,
		'addrule' => Action::CHANGE,
		'elsecondition' => Action::CHANGE,
		'endcondition' => Action::CHANGE,
		'getcomponents' => Action::READ,
		'getcomponenttree' => Action::READ,
		'getcontrols' => Action::READ,
		'gethttpdata' => Action::READ,
		'getitems' => Action::READ,
		'getrawvalue' => Action::READ,
		'getselecteditem' => Action::READ,
		'getselecteditems' => Action::READ,
		'getunsafevalues' => Action::READ,
		'getuntrustedvalues' => Action::READ,
		'getvalue' => Action::READ,
		'getvalues' => Action::READ,
		'isfilled' => Action::READ,
		'offsetset' => Action::ADD,
		'offsetunset' => Action::REMOVE,
		'removecomponent' => Action::REMOVE,
		'reset' => Action::WRITE,
		'setdefaults' => Action::WRITE,
		'setdefaultvalue' => Action::WRITE,
		'setdisabled' => Action::CHANGE,
		'setitems' => Action::CHANGE,
		'setnullable' => Action::CHANGE,
		'setomitted' => Action::CHANGE,
		'setprompt' => Action::CHANGE,
		'setrequired' => Action::CHANGE,
		'setvalidationscope' => Action::CHANGE,
		'setvalue' => Action::WRITE,
		'setvalues' => Action::WRITE,
	];

	private const VALUES = ['value' => true, 'values' => true];

	private const STATES = ['disabled' => true, 'items' => true, 'omitted' => true, 'required' => true];

	/** Methods called add that add no component. */
	private const NO_ADD = ['adderror' => true, 'addgroup' => true];

	private function __construct()
	{
	}

	/**
	 * @param string $name in lower case
	 * @return Action::*|null null for a method that only shows or asks something
	 */
	public static function ofMethod(string $name): ?string
	{
		if (isset(self::METHODS[$name])) {
			return self::METHODS[$name];
		}

		return !isset(self::NO_ADD[$name]) && preg_match('~^add[a-z]~', $name) === 1 ? Action::ADD : null;
	}

	/**
	 * @return Action::*|null
	 */
	public static function ofProperty(string $name, bool $written): ?string
	{
		if (isset(self::VALUES[$name])) {
			return $written ? Action::WRITE : Action::READ;
		}

		if ($written && self::isEvent($name)) {
			return Action::HANDLE;
		}

		return $written && isset(self::STATES[$name]) ? Action::CHANGE : null;
	}

	/**
	 * @param string $name in lower case
	 */
	public static function isCollection(string $name): bool
	{
		return in_array($name, ['getcomponents', 'getcomponenttree', 'getcontrols'], true);
	}

	public static function isEvent(string $property): bool
	{
		return preg_match('~^on[A-Z]~', $property) === 1;
	}

}
