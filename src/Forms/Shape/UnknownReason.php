<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

final class UnknownReason
{

	public const DYNAMIC_NAME = 'dynamic_name';

	public const VENDOR_MAGIC_CALL = 'vendor_magic_call';

	public const NON_ENUMERABLE_CLOSURE = 'non_enumerable_closure';

	/**
	 * The row factory of a replicator is a value the trace cannot resolve to a body (a property, a parameter, a
	 * non-constant callable, a method it cannot read): its rows exist, but what they hold is not known.
	 */
	public const UNRESOLVED_ROW_FACTORY = 'unresolved_row_factory';

	public const UNRESOLVED_ORIGIN = 'unresolved_origin';

	public const EXTENSION_METHOD = 'extension_method';

	public const UNFOLLOWED_CALL = 'unfollowed_call';

	public const CONTAINER_REFERENCE = 'container_reference';

	public const FORM_ALIASED = 'form_aliased';

	public const FIRST_CLASS_CALLABLE = 'first_class_callable';

	public const DYNAMIC_METHOD = 'dynamic_method';

	public const UNKNOWN_REMOVAL = 'unknown_removal';

	public const REBIND_UNPROVEN = 'rebind_unproven';

	/**
	 * A vendor registering method without an `@orisai-nette-form-adds` tag whose body refutes the naming convention (one component,
	 * named by the call's first argument).
	 */
	public const UNANNOTATED_REGISTRAR = 'unannotated_registrar';

	/**
	 * A form-mutating callable was handed to a parameter isImmediatelyInvokedCallable() answers MAYBE for, so whether
	 * its mutations happened before the form is returned is unknown.
	 */
	public const CALLBACK_TIMING = 'callback_timing';

	/**
	 * A form held in an object property has a write the per-class fold cannot enumerate: the property is reachable
	 * from outside the class, or a body other than the binding ones touches it in a way the walk cannot attribute.
	 */
	public const PROPERTY_WRITE_UNMODELLED = 'property_write_unmodelled';

	/**
	 * A component of this name is mutated from outside its builder by a site the fold cannot read precisely (an owner
	 * it cannot name, a local copy, a getter hop, a hand-over, a closure, a removal, an unfollowed mutation).
	 */
	public const EXTERNAL_MUTATION_UNMODELLED = 'external_mutation_unmodelled';

	/**
	 * A name reason: a handler was registered on a local form by a method that is no createComponent<Name>() factory
	 * returning it, and the form leaves the method, so what is added to it afterwards is not read.
	 */
	public const REGISTERED_OUTSIDE_FACTORY = 'registered_outside_factory';

	/**
	 * Produced only by FormShapeUnknownAccessRule, on its own copy of a shape: a read inside a closure of a form the
	 * closure captures runs when the closure is called, possibly after code outside the builder added the name.
	 */
	public const DEFERRED_READ = 'deferred_read';

	/**
	 * Produced only by the Latte+Forms bridge, for a form whose name set it cannot prove complete
	 * although the shape itself records no unknown.
	 */
	public const UNPROVEN_COMPLETE = 'unproven_complete';

	/**
	 * The trace building the shape spent its work budget (Composer::MAX_BODY_ENTRIES) and read no further call: what
	 * it holds is no complete list, and a name it lists may have been removed or replaced by code it did not read.
	 */
	public const TRACE_BUDGET = 'trace_budget';

	/**
	 * The form was asked for while computing an answer it is itself part of (forms whose traces read each other):
	 * the asker reads an open, empty form.
	 */
	public const CYCLE = 'cycle';

	/**
	 * A subclass outside the scanned code (an open project) may build the form of an abstract class otherwise.
	 */
	public const SUBCLASS = 'subclass';

	public const LOST_FIELD_UNKNOWN_REASONS = [
		self::CONTAINER_REFERENCE,
		self::FORM_ALIASED,
		self::FIRST_CLASS_CALLABLE,
		self::DYNAMIC_METHOD,
		self::UNKNOWN_REMOVAL,
		self::REBIND_UNPROVEN,
		self::CALLBACK_TIMING,
		// An unread write may remove or replace a listed name, not only add one.
		self::PROPERTY_WRITE_UNMODELLED,
		self::EXTERNAL_MUTATION_UNMODELLED,
		self::UNPROVEN_COMPLETE,
		self::TRACE_BUDGET,
	];

	private function __construct()
	{
	}

}
