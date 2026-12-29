<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Type\ComponentTypeNarrowing;
use OriPhpstan\Nette\Component\Type\DynamicChildRead;
use OriPhpstan\Nette\Component\Type\ReadNarrowing;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\NativeRead;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\ResolvingExpressions;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_unshift;
use function count;
use function implode;
use function is_string;
use function strtolower;

/**
 * The type of a read of a child (`$c['x']`, `$c->getComponent('x')`, `$c->offsetGet('x')`): the type the rest of the
 * analysis gives it, narrowed to the classes the component tree proves.
 */
final class ComponentReadTypeResolver implements ExpressionTypeResolverExtension
{

	private const ATTRIBUTE = 'oriNetteComponentReadOtherwise';

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ComponentChildren $children;

	private ReadNarrowing $narrowing;

	private OverriddenReads $overridden;

	private ?HandlerSenders $senders;

	private ResolvingExpressions $resolving;

	/** @var array<string, true> */
	private array $fromMixed = [];

	/**
	 * @param list<ComponentTypeNarrowing> $narrowings
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ComponentChildren $children,
		array $narrowings,
		OpenResolutions $resolutions,
		?HandlerSenders $senders = null
	)
	{
		$this->resolving = new ResolvingExpressions(self::class, $resolutions);
		$this->senders = $senders;
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->children = $children;
		$this->overridden = new OverriddenReads($children);
		$this->narrowing = new ReadNarrowing($narrowings);
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		$read = self::read($expr);
		if ($read === null) {
			return null;
		}

		if (NativeRead::isAsked($scope)) {
			return NativeRead::type($expr, $scope);
		}

		if ($expr->getAttribute(self::ATTRIBUTE) === true || $this->resolving->has($expr, $scope)) {
			return null;
		}

		$this->guard->validate();
		$this->resolving->add($expr, $scope);
		try {
			return $this->resolve($expr, $read[0], $read[1], $scope);
		} finally {
			$this->resolving->remove($expr, $scope);
		}
	}

	private function resolve(Expr $expr, Expr $receiver, Expr $name, Scope $scope): ?Type
	{
		$class = $scope->getClassReflection();
		$prefix = $class !== null && $class->is(IContainer::class) ? $this->pathFromThis($receiver, $scope) : null;
		$receiverType = $scope->getType($receiver);
		if ($prefix === null && !(new ObjectType(IContainer::class))->isSuperTypeOf($receiverType)->yes()) {
			return null;
		}

		$replacement = $this->replacementOf($expr, $scope);
		if ($replacement !== null) {
			return $replacement;
		}

		$names = ComponentPath::offsetNames($scope->getType($name));
		if ($names === []) {
			return $this->dynamicRead($expr, $receiverType, $name, $scope);
		}

		[$tree, $certain, $unknownBranch] = $this->treeType(
			$class === null || $prefix === null ? null : [$class->getName(), $prefix],
			$receiverType,
			$names,
			$scope,
		);
		$nullable = $this->nullableRead($expr, $receiverType, $scope);
		$narrowedByScope = $scope->hasExpressionType($expr)->yes();
		if ($unknownBranch && !$narrowedByScope) {
			$would = self::otherwise($expr, $scope);
			if ($would instanceof ErrorType || $would instanceof NeverType) {
				return null;
			}

			return self::withPresence(
				TypeCombinator::union($would, new ObjectType(IComponent::class)),
				$nullable,
				$certain,
			);
		}

		if ($tree === null) {
			$read = $this->readOnNarrowedMixed($expr, $receiver, $scope);
			if (!$nullable || $certain) {
				return $read;
			}

			$read ??= self::otherwise($expr, $scope);

			return $read instanceof MixedType ? null : TypeCombinator::addNull($read);
		}

		$would = self::otherwise($expr, $scope);
		$narrowed = $this->narrowing->narrowedRead($would, $tree, !$narrowedByScope);
		if ($narrowed === null) {
			// Answered rather than declined: an extension after this one re-entering the scope would otherwise get this
			// one's answer and stand aside, leaving a narrowing of the scope in place of the type.
			return self::withPresence($would, $nullable, $certain);
		}

		if ($would instanceof MixedType) {
			$this->fromMixed[self::nodeKey($scope, $expr)] = true;
		}

		return self::withPresence($narrowed, $nullable, $certain);
	}

	/** The type an override of offsetGet() declares for the read, unless the scope or the analysis knows a narrower one. */
	private function replacementOf(Expr $expr, Scope $scope): ?Type
	{
		$replacement = $scope->hasExpressionType($expr)->yes() ? null : $this->overridden->replacement($expr, $scope);
		if ($replacement === null) {
			return null;
		}

		// A scope keeps the type it answers, and a read below this one would get the answer without the replacement.
		return self::isNarrower(self::otherwise($expr, clone $scope), $replacement) ? null : $replacement;
	}

	/** Whether the rest of the analysis knows a class of the declared type. */
	private static function isNarrower(Type $would, Type $declared): bool
	{
		return ReadNarrowing::knows($would) && $declared->isSuperTypeOf($would)->yes();
	}

	/**
	 * `getComponent('x', false)` is null where the child may be missing: not null where the tree holds it on every
	 * path, nullable elsewhere; a form's children are the Forms shape's, a narrowing of the read the scope's.
	 */
	private function nullableRead(Expr $expr, Type $receiverType, Scope $scope): bool
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'getcomponent'
			|| !isset($expr->getArgs()[1])
			|| $scope->getType($expr->getArgs()[1]->value)->isTrue()->yes()
			|| $scope->hasExpressionType($expr)->yes()
		) {
			return false;
		}

		return (new ObjectType(self::FORMS_CONTAINER))->isSuperTypeOf($receiverType)->no();
	}

	/**
	 * The type of the read without this answer. A copy is asked: PHPStan keeps with the expression that every resolver
	 * declined it.
	 */
	private static function otherwise(Expr $expr, Scope $scope): Type
	{
		$copy = clone $expr;
		$copy->setAttribute(self::ATTRIBUTE, true);

		return $scope->getType($copy);
	}

	private static function withPresence(Type $type, bool $nullable, bool $certain): Type
	{
		if (!$nullable || $type instanceof MixedType) {
			return $type;
		}

		return $certain ? TypeCombinator::removeNull($type) : TypeCombinator::addNull($type);
	}

	/**
	 * A narrowing of the read itself (instanceof, isset()) is the scope's.
	 */
	private function dynamicRead(Expr $expr, Type $receiverType, Expr $name, Scope $scope): ?Type
	{
		if ($scope->hasExpressionType($expr)->yes()) {
			return null;
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'getcomponent'
		) {
			return DynamicChildRead::type($receiverType, $scope->getType($name), 'offsetGet', true, $scope);
		}

		$throw = $expr->getArgs()[1] ?? null;

		return DynamicChildRead::type(
			$receiverType,
			$scope->getType($name),
			'getComponent',
			$throw === null || $scope->getType($throw->value)->isTrue()->yes(),
			$scope,
		);
	}

	/**
	 * A read on a receiver this resolver narrowed from mixed is what a read on mixed is, unless the rest of the
	 * analysis knows better than the component model's own IComponent.
	 */
	private function readOnNarrowedMixed(Expr $expr, Expr $receiver, Scope $scope): ?Type
	{
		if (!isset($this->fromMixed[self::nodeKey($scope, $receiver)])) {
			return null;
		}

		$would = self::otherwise($expr, $scope);

		return TypeCombinator::removeNull($would)->equals(new ObjectType(IComponent::class)) ? new MixedType() : $would;
	}

	private static function nodeKey(Scope $scope, Expr $expr): string
	{
		return $scope->getFile() . '|' . $expr->getStartFilePos() . '|' . $expr->getEndFilePos();
	}

	/**
	 * @param array{string, string}|null $fromThis
	 * @param non-empty-list<string> $names
	 * @return array{Type|null, bool, bool} the classes (null when the tree knows none), whether the child is present on
	 *   every path, whether a branch of the join gives a child of a class the tree does not know
	 */
	private function treeType(?array $fromThis, Type $receiverType, array $names, Scope $scope): array
	{
		$asks = [];
		if ($fromThis !== null) {
			[$owner, $prefix] = $fromThis;
			foreach ($names as $name) {
				$asks[] = [$owner, $prefix === '' ? $name : $prefix . '-' . $name];
			}
		} else {
			foreach ($receiverType->getObjectClassNames() as $class) {
				foreach ($names as $name) {
					$asks[] = [$class, $name];
				}
			}
		}

		if ($asks === []) {
			return [null, false, false];
		}

		$types = [];
		$known = true;
		$certain = true;
		$unknownBranch = false;
		foreach ($asks as [$class, $path]) {
			$answer = $this->children->childOf($class, $path);
			if ($answer === null) {
				$known = false;
				$certain = false;

				continue;
			}

			$certain = $certain && $answer->getPresence() === Certainty::HAPPENS;

			$answer->track($scope);

			$childTypes = [];
			foreach ($answer->getClasses() as $childClass) {
				$childTypes[] = new ObjectType($childClass);
			}

			$type = TypeCombinator::union(...$childTypes);
			$known = $known && ReadNarrowing::knows($type);
			$unknownBranch = $unknownBranch || ReadNarrowing::joinsUnknown($answer->getClasses());
			$types[] = $type;
		}

		return [$known ? TypeCombinator::union(...$types) : null, $certain, $unknownBranch];
	}

	private function senderPath(string $variable, Scope $scope): ?string
	{
		$class = $scope->getClassReflection();
		$method = $scope->getFunctionName();
		if ($this->senders === null || $class === null || $method === null || $scope->isInAnonymousFunction()) {
			return null;
		}

		return $this->senders->pathOf($class->getName(), $method, $variable);
	}

	/**
	 * @return array{Expr, Expr, bool}|null
	 */
	private static function read(Expr $expr): ?array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null ? null : [$expr->var, $expr->dim, false];
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
		) {
			return null;
		}

		$method = strtolower($expr->name->toString());
		if ($method !== 'getcomponent' && $method !== 'offsetget') {
			return null;
		}

		$args = $expr->getArgs();
		if ($args === [] || $args[0]->unpack || $args[0]->name !== null) {
			return null;
		}

		return [$expr->var, $args[0]->value, isset($args[1])];
	}

	/**
	 * The path of literal names a receiver reads from `$this` ('' for `$this` itself), or null; a handler's parameter
	 * that is the object the handler was registered on reads from that object's path.
	 */
	private function pathFromThis(Expr $receiver, Scope $scope): ?string
	{
		$segments = [];
		while (true) {
			if ($receiver instanceof Variable && $receiver->name === 'this') {
				return implode('-', $segments);
			}

			if ($receiver instanceof Variable && is_string($receiver->name)) {
				$sender = $this->senderPath($receiver->name, $scope);
				if ($sender === null) {
					return null;
				}

				return implode('-', $sender === '' ? $segments : [$sender, ...$segments]);
			}

			$read = self::read($receiver);
			if ($read === null || $read[2] || $this->overridden->replacement($receiver, $scope) !== null) {
				return null;
			}

			$names = ComponentPath::offsetNames($scope->getType($read[1]));
			if (count($names) !== 1) {
				return null;
			}

			array_unshift($segments, $names[0]);
			$receiver = $read[0];
		}
	}

}
