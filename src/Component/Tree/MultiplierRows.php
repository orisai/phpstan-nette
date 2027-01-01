<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container as FormsContainer;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function is_string;
use function strtolower;

/**
 * The children a Nette\Application\UI\Multiplier creates when they are read or checked, whatever their names.
 */
final class MultiplierRows
{

	public const TIP = 'The multiplier creates a child it lacks when the child is read, by the check too. Iterate'
		. ' getComponents() to know which exist.';

	private ComponentChildren $children;

	private AttachmentTracer $tracer;

	private OverriddenReads $overridden;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		ComponentChildren $children,
		AttachmentTracer $tracer,
		OverriddenReads $overridden,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->children = $children;
		$this->tracer = $tracer;
		$this->overridden = $overridden;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * The name of the child a check of an offset finds for certain because its receiver, a multiplier held on every path,
	 * creates it.
	 */
	public function checkedName(Expr $receiver, Expr $offset, Scope $scope): ?string
	{
		$name = self::name($offset, $scope);
		if ($name === null || !$this->creates($receiver, $name, $scope)) {
			return null;
		}

		while ($receiver instanceof ArrayDimFetch && $receiver->dim !== null) {
			$from = self::name($receiver->dim, $scope);
			$receiver = $receiver->var;
			if (
				$from === null
				|| (!$this->creates($receiver, $from, $scope) && !$this->holds($receiver, $from, $scope))
			) {
				return null;
			}
		}

		// PHPStan answers a node of a check with null already removed, a copy of it with its own type.
		return $scope->getType(clone $receiver)->isObject()->yes() ? $name : null;
	}

	/**
	 * Whether the receiver is read through a child a multiplier may not create.
	 */
	public function mayLack(Expr $receiver, Scope $scope): bool
	{
		while ($receiver instanceof ArrayDimFetch && $receiver->dim !== null) {
			$name = self::name($receiver->dim, $scope);
			$receiver = $receiver->var;
			if (
				self::isMultiplier($receiver, $scope)
				&& ($name === null || !$this->creates($receiver, $name, $scope))
			) {
				return true;
			}
		}

		return false;
	}

	private static function name(Expr $offset, Scope $scope): ?string
	{
		$names = ComponentPath::offsetNames($scope->getType($offset));

		return count($names) === 1 && ComponentPath::isValidSegment($names[0]) ? $names[0] : null;
	}

	/**
	 * Whether the receiver, where it is an object, is a multiplier that never gets null from its factory.
	 */
	public function creates(Expr $receiver, string $name, Scope $scope): bool
	{
		if (
			!self::isMultiplier($receiver, $scope)
			|| !ComponentPath::isValidSegment($name)
			|| $this->overridden->given($receiver, $receiver, $scope) !== null
		) {
			return false;
		}

		if ($this->refusesNull()) {
			return true;
		}

		$trace = $this->tracer->trackedTraceAt($scope);
		$read = $trace === null ? null : $trace->readAt($receiver, $name);
		if ($read !== null && $read[3] !== null) {
			return $read[3];
		}

		$from = ChildRead::of($receiver) ?? $this->readInto($receiver, $scope);
		$names = $from === null ? [] : ComponentPath::offsetNames($scope->getType($from[1]));
		if ($from === null || count($names) !== 1) {
			return false;
		}

		$held = $trace === null ? null : $trace->readAt($from[0], $names[0]);
		if ($held !== null && $held[4]) {
			// The class answers for the child its factory or constructor gives.
			return false;
		}

		$owners = $scope->getType($from[0])->getObjectClassNames();
		foreach ($owners as $owner) {
			$child = $this->children->childOf($owner, $names[0]);
			if ($child === null) {
				return false;
			}

			$child->track($scope);
			if (!$child->isCreatingEveryChild()) {
				return false;
			}
		}

		return $owners !== [];
	}

	/**
	 * The read of a child of `$this` by a literal name a local holds the value of, in the form of ChildRead::of().
	 *
	 * @return array{Expr, Expr, Expr|null}|null
	 */
	private function readInto(Expr $local, Scope $scope): ?array
	{
		if (!$local instanceof Variable || !is_string($local->name)) {
			return null;
		}

		$assigned = $this->tracer->assignedTo($local->name, $local, $scope);
		$read = $assigned === null ? null : ChildRead::of($assigned);

		return $read !== null
			&& $read[0] instanceof Variable
			&& $read[0]->name === 'this'
			&& ComponentPath::offsetName($read[1]) !== null
				? $read
				: null;
	}

	private static function isMultiplier(Expr $receiver, Scope $scope): bool
	{
		return $scope->getType($receiver)->getObjectClassNames() === [Multiplier::class];
	}

	/**
	 * Whether Multiplier::createComponent() declares a return type without null, so that a factory giving null throws.
	 */
	private function refusesNull(): bool
	{
		$type = $this->reflectionProvider->getClass(Multiplier::class)
			->getNativeReflection()
			->getMethod('createComponent')
			->getReturnType();

		return $type !== null && !$type->allowsNull();
	}

	/**
	 * Whether the receiver, a container of the component model that is no form's, holds the child on every path.
	 */
	private function holds(Expr $receiver, string $name, Scope $scope): bool
	{
		$function = $scope->getFunction();
		if (
			// The class answers what the constructor leaves, not what it holds while it runs.
			(
				$receiver instanceof Variable
				&& $receiver->name === 'this'
				&& $function !== null
				&& strtolower($function->getName()) === '__construct'
			)
			|| $this->overridden->given($receiver, $receiver, $scope) !== null
		) {
			return false;
		}

		$owners = $scope->getType($receiver)->getObjectClassNames();
		$formless = true;
		foreach ($owners as $owner) {
			$class = $this->reflectionProvider->hasClass($owner) ? $this->reflectionProvider->getClass($owner) : null;
			if (
				$class === null
				|| !$class->is(IContainer::class)
				|| !$class->getNativeReflection()->hasMethod('offsetExists')
				|| !AttachmentTransitions::isComponentModelMethod(
					$class->getNativeReflection()->getMethod('offsetExists'),
				)
			) {
				return false;
			}

			$formless = $formless && !$class->is(FormsContainer::class);
		}

		$trace = $this->tracer->trackedTraceAt($scope);
		$read = $trace === null ? null : $trace->readAt($receiver, $name);
		if ($read !== null && ($read[0] === Certainty::HAPPENS || $read[0] === Certainty::NEVER || $read[4])) {
			return $read[0] === Certainty::HAPPENS;
		}

		foreach ($formless ? $owners : [] as $owner) {
			$child = $this->children->childOf($owner, $name);
			if ($child === null) {
				return false; // @codeCoverageIgnore the owner is a container, the name is a valid one
			}

			$child->track($scope);
			if ($child->getPresence() !== Certainty::HAPPENS) {
				return false;
			}
		}

		return $formless && $owners !== [];
	}

}
