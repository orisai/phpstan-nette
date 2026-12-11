<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use function in_array;
use function spl_object_id;
use function strtolower;

/**
 * A form held in `$this->prop`, said in the only vocabulary the shape walk speaks.
 *
 * The walk tracks ONE VARIABLE NAME: every mutation it can attribute is spelled `$name->add*()`,
 * `$name['x'] = …` or `unset($name['x'])`, and a
 * property-held form matches none of those spellings. It is not modelled imprecisely — it is unspoken.
 * So rewrite() hands the walk a CLONE of a method body in which every `$this->prop` reads as a
 * variable of a name no PHP source can bind, followed by a return of it. The existing fold then
 * applies verbatim, rebind markers, factory/constructor compensations and all, and no second walker
 * exists to drift away from the first.
 *
 * The clone is not optional: the analysis AST of a file is shared with every other consumer of it.
 *
 * The scans answer what the rewrite cannot. bindsProperty() names the fold's sources.
 * hasUnattributableAccess() names the writes the fold structurally cannot follow — a receiver other
 * than `$this` (legal for a private property between two instances of the declaring class), a
 * dynamic property name, a by-ref or compound binding, or a return that hands the form to a caller —
 * each of which must OPEN the resulting shape, because a shape silently missing a member is the
 * false "this field does not exist" this whole channel is built to avoid.
 */
final class PropertyFormAccess
{

	private const READING_METHODS = [
		'getvalues',
		'getuntrustedvalues',
		'getcomponent',
		'getcomponents',
		'offsetget',
		'offsetexists',
		'issubmitted',
		'issuccess',
		'isvalid',
		'haserrors',
		'geterrors',
	];

	private function __construct()
	{
	}

	public static function namesProperty(Node $node, string $propertyName): bool
	{
		return ($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch)
			&& $node->var instanceof Variable
			&& $node->var->name === 'this'
			&& $node->name instanceof Identifier
			&& $node->name->toString() === $propertyName;
	}

	public static function mentionsProperty(ClassMethod $method, string $propertyName): bool
	{
		return self::find($method, static fn (Node $node): bool => self::namesProperty($node, $propertyName));
	}

	/**
	 * Whether the method binds the property with a plain assignment — the one binding family the fold
	 * can read, since the rewritten `$name = …` is exactly what its rebind kinds and its factory /
	 * constructor compensations are written against. Every other binding family reaches the caller
	 * through hasUnattributableAccess() instead.
	 */
	public static function bindsProperty(ClassMethod $method, string $propertyName): bool
	{
		return self::find(
			$method,
			static fn (Node $node): bool => $node instanceof Assign && self::namesProperty($node->var, $propertyName),
		);
	}

	public static function hasUnattributableAccess(ClassMethod $method, string $propertyName): bool
	{
		return self::find($method, static function (Node $node) use ($propertyName): bool {
			if ($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch) {
				$isThis = $node->var instanceof Variable && $node->var->name === 'this';

				// $other->prop reaches the same class's property from another instance; $this->$name
				// may or may not be this property, and no per-class fold can tell which.
				return $node->name instanceof Identifier
					? !$isThis && $node->name->toString() === $propertyName
					: $isThis;
			}

			if ($node instanceof AssignRef) {
				return self::namesProperty($node->var, $propertyName)
					|| self::namesProperty($node->expr, $propertyName);
			}

			if ($node instanceof AssignOp) {
				return self::namesProperty($node->var, $propertyName);
			}

			// A returned form is a mutable reference in the caller's hands, whatever the property's
			// own visibility says.
			return $node instanceof Return_
				&& $node->expr !== null
				&& self::namesProperty($node->expr, $propertyName);
		});
	}

	// Whether the method only reads what the property holds: every `$this->prop` is read by name (`[…]` not written to),
	// by a property (`->values`) or by a method of a form that changes nothing.
	public static function onlyReadsProperty(ClassMethod $method, string $propertyName): bool
	{
		$fetches = [];
		$reads = [];
		$writes = [];
		foreach ((new NodeFinder())->find($method->getStmts() ?? [], static fn (): bool => true) as $node) {
			if (self::namesProperty($node, $propertyName)) {
				$fetches[spl_object_id($node)] = true;
			}

			if (
				($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
				&& $node->name instanceof Identifier
				&& in_array(strtolower($node->name->toString()), self::READING_METHODS, true)
			) {
				$reads[spl_object_id($node->var)] = true;
			}

			if (
				$node instanceof ArrayDimFetch
				|| $node instanceof PropertyFetch
				|| $node instanceof NullsafePropertyFetch
			) {
				$reads[spl_object_id($node->var)] = true;
			}

			$targets = $node instanceof Unset_
				? $node->vars
				: ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp ? [$node->var] : []);
			foreach ($targets as $target) {
				if ($target instanceof ArrayDimFetch) {
					$writes[spl_object_id($target->var)] = true;
				}
			}
		}

		foreach ($fetches as $id => $_) {
			if (!isset($reads[$id]) || isset($writes[$id])) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param callable(Node): bool $predicate
	 */
	private static function find(ClassMethod $method, callable $predicate): bool
	{
		return (new NodeFinder())->findFirst($method->getStmts() ?? [], $predicate) !== null;
	}

}
