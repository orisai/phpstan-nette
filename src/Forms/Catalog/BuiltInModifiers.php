<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

/**
 * The lowercased names of the control and container methods the forms trace models by name.
 */
final class BuiltInModifiers
{

	public const NAMES = [
		'setrequired' => true,
		'setnullable' => true,
		'setdisabled' => true,
		'setomitted' => true,
		'setdefaultvalue' => true,
		'setvalue' => true,
		'setfixedvalue' => true,
		'setitems' => true,
		'checkdefaultvalue' => true,
		'addrule' => true,
		'addfilter' => true,
		'setmappedtype' => true,
		'setvalidationscope' => true,
		'setdefaults' => true,
		'setvalues' => true,
	];

}
