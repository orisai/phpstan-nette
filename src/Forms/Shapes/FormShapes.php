<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

/**
 * The form shapes the traced paths build, with what each answer depends on.
 */
interface FormShapes
{

	/** The variable name local() answers a call's result under, at the call's end offset (`$this->create()['x']`). */
	public const RESULT = "\0result";

	/**
	 * The form an object of the owner class holds at a component path (`a-b` is `['a']['b']`) after its constructor
	 * and a read of the path.
	 */
	public function shapeOf(string $ownerClass, string $path): ShapeAnswer;

	/**
	 * The form the factory of the name gives an object of exactly the class, its subclasses' forms not joined.
	 */
	public function exactShapeOf(string $ownerClass, string $name): ShapeAnswer;

	/**
	 * The form control an object of the class holds under the name, as an empty shape of its class.
	 */
	public function controlOf(string $ownerClass, string $name): ShapeAnswer;

	/**
	 * The form a handler method of the class is given at a parameter.
	 */
	public function handlerParam(string $class, string $method, int $index): ShapeAnswer;

	/**
	 * The form a property of the class holds once a method binding it (`$this->form = new Form()`) returns, each method
	 * of the class reading the property possibly run after it, the binders joined.
	 */
	public function property(string $class, string $property): ShapeAnswer;

	/**
	 * The form a first-party method of the class returns, called on a new instance (`$builder->createForm()`).
	 */
	public function factoryMethod(string $class, string $method): ShapeAnswer;

	/**
	 * The form a method a button's `onClick` holds is handed through `$button->getForm()`: the forms holding the buttons
	 * the class's createComponent<Name>() factories append it to, joined.
	 */
	public function buttonForm(string $class, string $method): ShapeAnswer;

	/**
	 * The form a local of a method holds at a read and where the body is left.
	 *
	 * @param int $at the file offset of the read inside the method's body
	 */
	public function local(string $class, string $method, string $variable, int $at): LocalAnswer;

	/**
	 * Whether the trace reads the bodies of the file (a call result is answered only of a callee it reads).
	 */
	public function isFirstParty(string $file): bool;

	/**
	 * The form a local of the statements a file runs at its top level holds at a read, as local().
	 */
	public function script(string $file, string $variable, int $at): LocalAnswer;

	/**
	 * The form a local of a function the file declares outside classes holds at a read, as local().
	 *
	 * @param string $function the fully qualified name
	 */
	public function functionLocal(string $file, string $function, string $variable, int $at): LocalAnswer;

	/**
	 * @return non-empty-list<string>|null the components whose createComponent<Name>() factories of the class append
	 *     the method to an event, null where a method that is no such factory appends it or none does
	 */
	public function handlerFactories(string $class, string $method): ?array;

}
