<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

final class UnknownReason
{

	public const DYNAMIC_NAME = 'dynamic_name';

	/**
	 * The row factory of a replicator is a value the trace cannot resolve to a body (a property, a parameter, a
	 * non-constant callable, a method it cannot read): its rows exist, but what they hold is not known.
	 */
	public const UNRESOLVED_ROW_FACTORY = 'unresolved_row_factory';

	public const UNRESOLVED_ORIGIN = 'unresolved_origin';

	public const EXTENSION_METHOD = 'extension_method';

	public const UNFOLLOWED_CALL = 'unfollowed_call';

	/**
	 * A handler stored on an event the trace does not run may add a component to the form later, after the shape was
	 * read.
	 */
	public const CALLBACK_TIMING = 'callback_timing';

	/**
	 * A form held in an object property may be written by code the trace does not read: the property is reachable from
	 * outside the class, or a method uses it on another object or in a way the trace cannot attribute.
	 */
	public const PROPERTY_WRITE_UNMODELLED = 'property_write_unmodelled';

	/**
	 * A component of this name is mutated from outside its builder by a site the fold cannot read precisely (an owner
	 * it cannot name, a local copy, a getter hop, a hand-over, a closure, a removal, an unfollowed mutation).
	 */
	public const EXTERNAL_MUTATION_UNMODELLED = 'external_mutation_unmodelled';

	/**
	 * A scope tag of the component holding the form allows code outside it to add components of any name.
	 */
	public const ALLOWED_OUTSIDE = 'allowed_outside';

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
