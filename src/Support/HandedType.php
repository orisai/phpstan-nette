<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\Type\Type;

/**
 * A type of a value PHP code hands to a template that knows more than its class. It reaches the template as a PHPDoc
 * type `HandedType<Its\Class, '…'>`, which a TypeNodeResolverExtension of its area reads back.
 */
interface HandedType
{

	/**
	 * The same type, its precise description being the PHPDoc type.
	 */
	public function spelled(): Type;

	/**
	 * @param string $renderer the class handing the value to the template
	 */
	public function ofRenderer(string $renderer): Type;

	/**
	 * The type of a variable that may hold another value too, given by code not followed.
	 */
	public function replaceable(): Type;

	/**
	 * @param string $class the class a template declares, one of the type's own or its ancestors
	 */
	public function declaredAs(string $class): Type;

}
