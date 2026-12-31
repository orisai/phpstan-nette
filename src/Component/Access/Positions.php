<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function preg_match;

/**
 * Where the component an expression gives is, read from the expression: `$this['a']['b']` from `$this` down, a
 * variable by what it is assigned, a component created or kept as its creator's.
 */
final class Positions
{

	private const DEPTH = 12;

	private const ALTERNATIVES = 8;

	/** Members giving a component further up the tree. */
	private const UP = ['getparent', 'getpresenter', 'getpresenterifexists', 'lookup', 'parent', 'presenter'];

	private ComponentScopes $scopes;

	private Bindings $bindings;

	private ScopeWalk $walk;

	private TemplateActors $templates;

	private Callees $callees;

	private GivenComponents $given;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, bool> */
	private array $components = [];

	public function __construct(
		ComponentScopes $scopes,
		Bindings $bindings,
		ScopeWalk $walk,
		TemplateActors $templates,
		Callees $callees,
		GivenComponents $given,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->callees = $callees;
		$this->given = $given;
		$this->walk = $walk;
		$this->templates = $templates;
		$this->scopes = $scopes;
		$this->bindings = $bindings;
	}

	/**
	 * @return list<Position> one per object it may be; none where it is no component, a parameter, whose caller acts, or
	 *   a component the analysis cannot place
	 */
	public function of(Expr $expr, Scope $scope): array
	{
		return $this->resolve($expr, $scope, 0) ?? [];
	}

	/**
	 * The component classes an expression may be of.
	 *
	 * @return list<ClassReflection>
	 */
	public function classesOf(Expr $expr, Scope $scope): array
	{
		$classes = [];
		foreach (TypeCombinator::removeNull($scope->getType($expr))->getObjectClassReflections() as $class) {
			if ($this->isComponent($class)) {
				$classes[] = $class;
			}
		}

		return $classes;
	}

	/**
	 * The components of a name inside the ones at the positions.
	 *
	 * @param list<Position> $positions
	 * @param list<ClassReflection> $classes those the component may be of, none where not known
	 * @return list<Position>
	 */
	public function inside(array $positions, ?string $name, array $classes, Scope $scope): array
	{
		$inside = [];
		foreach ($positions as $position) {
			$down = $position->down($name);
			// A template of several renderers types its reads by their common class.
			$known = $classes === [] && $this->templates->isTemplate($scope)
				? $this->walk->classesAt($down, $scope)
				: $classes;
			foreach ($known === [] ? [null] : $known as $class) {
				$entered = $class !== null && $this->scopes->isScope($class)
					? $down->enter($class, $this->isOfScope($scope, $class))
					: $down;
				$inside[$entered->describe()] ??= $entered;
			}
		}

		return count($inside) > self::ALTERNATIVES ? [] : array_values($inside);
	}

	/**
	 * Whether the expression gives what the parent class's factory of the name gave the object the code runs on.
	 */
	public function isOfParentFactory(Expr $expr, string $name, Scope $scope): bool
	{
		$positions = $this->of($expr, $scope);
		foreach ($positions as $position) {
			$crossed = $position->getCrossed();
			$held = $position->getPath() === [] && $crossed !== [] ? $crossed[count($crossed) - 1] : $position;
			if (!$held->isOwn() || $held->getPath() !== [$name]) {
				return false;
			}
		}

		return $positions !== [];
	}

	/**
	 * @return list<string|null> the names of a path, null for one that is not known
	 */
	public static function namesOf(?Expr $name, Scope $scope): array
	{
		$names = $name === null ? [] : ComponentPath::offsetNames($scope->getType($name));

		return count($names) === 1 ? ComponentPath::split($names[0]) : [null];
	}

	/**
	 * How the way from the object the code runs on to the component starts, by the method of it returning the component
	 * too.
	 *
	 * @return Position::UNNAMED|Position::EACH|null null where the names are followed or the way starts elsewhere
	 */
	public function startOf(Position $position, Scope $scope): ?string
	{
		$getter = $position->getGetter();
		if ($position->getStart() !== null || $getter === null) {
			return $position->getStart();
		}

		$callee = $this->callees->of($getter, $scope);

		return $callee === null ? null : $this->given->startOf($callee, $scope);
	}

	/**
	 * The position of a component known to be of the class, inside it where the class is a scope.
	 */
	public function entered(Position $position, ClassReflection $class, Scope $scope): Position
	{
		return $position->getPath() !== [] && $this->scopes->isScope($class)
			? $position->enter($class, $this->isOfScope($scope, $class))
			: $position;
	}

	/**
	 * Whether what is done to the component of the name is seen by the reads of it: the index of the forms follows the
	 * same names.
	 */
	private function isFollowed(?Expr $name, Scope $scope): bool
	{
		if (ComponentPath::offsetName($name) !== null) {
			return true;
		}

		$class = $scope->getClassReflection();
		$names = WrittenNames::of($name, $this->bindings->at($scope));

		return $names !== null && $class !== null && WrittenNames::areKnown(
			$names,
			$class->getName(),
			$this->reflectionProvider,
		);
	}

	/**
	 * @return list<Position>|null
	 */
	private function resolve(Expr $expr, Scope $scope, int $depth): ?array
	{
		if ($depth > self::DEPTH) {
			return null;
		}

		$depth++;
		if ($expr instanceof Variable) {
			return $this->variable($expr, $scope, $depth);
		}

		if ($expr instanceof Assign) {
			return $this->resolve($expr->expr, $scope, $depth);
		}

		if ($expr instanceof Ternary) {
			return $this->any([$expr->if ?? $expr->cond, $expr->else], $scope, $depth);
		}

		if ($expr instanceof Coalesce) {
			return $this->any([$expr->left, $expr->right], $scope, $depth);
		}

		if ($expr instanceof Match_) {
			$arms = [];
			foreach ($expr->arms as $arm) {
				$arms[] = $arm->body;
			}

			return $this->any($arms, $scope, $depth);
		}

		if (FileBindings::isElement($expr)) {
			return $this->element($expr, $scope, $depth);
		}

		if (FileBindings::isKey($expr)) {
			return null;
		}

		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null ? null : $this->child($expr, $expr->var, $expr->dim, $scope, $depth);
		}

		if ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
			return $this->call($expr, $scope, $depth);
		}

		if ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch) {
			$own = $expr->var instanceof Variable && $expr->var->name === 'this';
			if (!$expr->name instanceof Identifier || (!$own && $this->classesOf($expr->var, $scope) !== [])) {
				return $expr->name instanceof Identifier && in_array($expr->name->toString(), self::UP, true)
					? $this->held($expr, $scope, Actor::ANYONE)
					: $this->ofMember($expr, $expr->var, [[null]], $scope, $depth);
			}

			return $this->held(
				$expr,
				$scope,
				in_array($expr->name->toString(), self::UP, true) ? Actor::ANYONE : Actor::PARENT,
			);
		}

		if ($expr instanceof StaticCall) {
			return $this->parentFactory($expr, $scope) ?? $this->held($expr, $scope, Actor::PARENT);
		}

		return $expr instanceof New_
			|| $expr instanceof Clone_
			|| $expr instanceof FuncCall
			|| $expr instanceof StaticPropertyFetch
			? $this->held($expr, $scope, Actor::PARENT)
			: null;
	}

	/**
	 * @return list<Position>|null
	 */
	private function variable(Variable $variable, Scope $scope, int $depth): ?array
	{
		if ($variable->name === 'this') {
			$class = self::actorOf($scope);

			return $class === null || !$this->isComponent($class)
				? null
				: [new Position($class, Position::INSIDE, [], [], true)];
		}

		if ($this->templates->isTemplate($scope)) {
			return $this->templateVariable($variable, $scope);
		}

		$bound = $this->bindings->at($scope)->of($variable);
		if ($bound === FileBindings::UNASSIGNED) {
			return $this->held($variable, $scope, Actor::PARENT);
		}

		if (is_int($bound)) {
			return $bound === FileBindings::PARAMETER || $bound === FileBindings::CLOSURE_PARAMETER
				? $this->parameter($variable, $scope)
				: $this->found($variable, $scope);
		}

		return $this->narrowed($this->any($bound, $scope, $depth), $variable, $scope);
	}

	/**
	 * What a callable takes; the caller of any other method acts itself.
	 *
	 * @return list<Position>|null
	 */
	private function parameter(Variable $parameter, Scope $scope): ?array
	{
		if ($this->classesOf($parameter, $scope) === []) {
			return null;
		}

		$receivers = $this->bindings->handlersAt($scope)->receiversOf(
			$this->bindings->at($scope)->functionOf($parameter),
		);
		if ($receivers === null) {
			return null;
		}

		foreach ($receivers as $receiver) {
			if ($this->mayBeSender($parameter, $receiver, $scope)) {
				return [new Position(null, Actor::ANYONE)];
			}
		}

		return $this->found($parameter, $scope);
	}

	/**
	 * Whether an event of the receiver may give the parameter the receiver itself, or a button's event its form.
	 */
	private function mayBeSender(Variable $parameter, Expr $receiver, Scope $scope): bool
	{
		$senders = $this->receiverClasses($receiver, $scope, 0);
		if ($senders === null) {
			return true;
		}

		foreach ($senders as $sender) {
			foreach ($this->classesOf($parameter, $scope) as $class) {
				if (
					self::isInside($class, $sender)
					|| ($class->is(Form::class) && $this->isComponent($sender) && !$sender->is(IContainer::class))
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The classes an expression of the code around a callable may be of, as code of the callable knows them.
	 *
	 * @return non-empty-list<ClassReflection>|null null where not known
	 */
	private function receiverClasses(Expr $receiver, Scope $scope, int $depth): ?array
	{
		if ($receiver instanceof Variable && $receiver->name !== 'this') {
			$bound = $this->bindings->at($scope)->of($receiver);
			$classes = [];
			foreach (is_array($bound) && $depth < self::DEPTH ? $bound : [] as $value) {
				$known = $this->receiverClasses($value, $scope, $depth + 1);
				if ($known === null) {
					return null;
				}

				$classes = [...$classes, ...$known];
			}

			return $classes === [] ? null : $classes;
		}

		$foreign = (new NodeFinder())->findFirst(
			$receiver,
			static fn (Node $node): bool => $node instanceof Variable && $node->name !== 'this',
		);
		$classes = $foreign === null
			? TypeCombinator::removeNull($scope->getType($receiver))->getObjectClassReflections()
			: [];

		return $classes === [] ? null : $classes;
	}

	/**
	 * @return list<Position>|null
	 */
	private function templateVariable(Variable $variable, Scope $scope): ?array
	{
		$isRenderer = $variable->name === TemplateActors::RENDERER;
		$classes = $isRenderer
			? $this->templates->renderersOf($scope)
			: $this->templates->presentersOf($variable, $scope);
		if ($classes === null || $classes === []) {
			if ($isRenderer) {
				return $this->held($variable, $scope, Position::INSIDE);
			}

			return $classes === null
				? $this->found($variable, $scope) ?? $this->held($variable, $scope, Actor::PARENT)
				: $this->held($variable, $scope, Actor::ANYONE);
		}

		$positions = [];
		foreach ($classes as $class) {
			$positions[] = new Position(
				$class,
				$isRenderer || $this->isOfScope($scope, $class) ? Position::INSIDE : Actor::ANYONE,
			);
		}

		return $positions;
	}

	/**
	 * @param list<Position>|null $positions
	 * @return list<Position>|null those the variable holds, of the class a check of it proved
	 */
	private function narrowed(?array $positions, Variable $variable, Scope $scope): ?array
	{
		$position = $positions !== null && count($positions) === 1 ? $positions[0] : null;
		if ($position === null) {
			return $positions;
		}

		$classes = $this->classesOf($variable, $scope);
		if ($position->getPath() !== []) {
			if (count($classes) !== 1 || !$this->scopes->isScope($classes[0])) {
				return $positions;
			}

			$entered = $position->enter($classes[0], $this->isOfScope($scope, $classes[0]));

			return [$position->isGiven() ? $entered->givenBy($position, $entered->getActor()) : $entered];
		}

		$class = $position->getScope();
		if ($class === null || count($classes) !== 1) {
			return $positions;
		}

		return $classes[0]->getName() !== $class->getName() && $classes[0]->is($class->getName())
			? [$position->of($classes[0], $this->isOfScope($scope, $classes[0]))]
			: $positions;
	}

	/**
	 * @param list<Expr> $exprs
	 * @return list<Position>|null
	 */
	private function any(array $exprs, Scope $scope, int $depth): ?array
	{
		$positions = [];
		foreach ($exprs as $expr) {
			if ($scope->getType($expr)->isNull()->yes()) {
				continue;
			}

			$resolved = $this->resolve($expr, $scope, $depth);
			if ($resolved === null) {
				return null;
			}

			$positions = [...$positions, ...$resolved];
		}

		return count($positions) > self::ALTERNATIVES ? null : self::distinct($positions);
	}

	/**
	 * @param Position::INSIDE|Actor::PARENT|Actor::ANYONE $actor
	 * @return list<Position>|null
	 */
	private function held(Expr $expr, Scope $scope, string $actor): ?array
	{
		$positions = [];
		foreach ($this->classesOf($expr, $scope) as $class) {
			if ($this->scopes->isScope($class)) {
				$isInside = $this->isOfScope($scope, $class);
				$positions[] = new Position($class, $isInside ? Position::INSIDE : $actor);
			} else {
				$positions[] = $actor === Actor::ANYONE
					? new Position($class, $actor)
					: new Position(null, Position::INSIDE);
			}
		}

		return $positions === [] ? null : $positions;
	}

	/**
	 * @return list<Position>|null
	 */
	private function child(Expr $read, Expr $container, ?Expr $name, Scope $scope, int $depth): ?array
	{
		$positions = $this->resolve($container, $scope, $depth);
		if ($positions === null && $this->classesOf($container, $scope) === []) {
			return $this->taken($read, $container, $scope);
		}

		if ($positions === null || $positions === []) {
			return $positions;
		}

		if (!$this->isFollowed($name, $scope)) {
			foreach ($positions as $i => $position) {
				if ($position->isOwn() && $position->getPath() === []) {
					$positions[$i] = $position->startingAt(Position::UNNAMED);
				}
			}
		}

		$names = self::namesOf($name, $scope);
		if (count($names) === 1) {
			return $this->inside($positions, $names[0], $this->classesOf($read, $scope), $scope);
		}

		foreach ($names as $segment) {
			$container = new ArrayDimFetch($container, new String_((string) $segment));
			$positions = $this->inside($positions, $segment, $this->classesOf($container, $scope), $scope);
		}

		return $positions;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 * @return list<Position>|null
	 */
	private function call(Expr $call, Scope $scope, int $depth): ?array
	{
		if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
			return null;
		}

		$name = $call->name->toLowerString();
		$arguments = ActionSites::arguments($call);
		if ($name === 'getcomponent' || $name === 'offsetget') {
			return $this->child($call, $call->var, $arguments[0] ?? $arguments['name'] ?? null, $scope, $depth);
		}

		if (in_array($name, self::UP, true)) {
			return $this->held($call, $scope, Actor::ANYONE);
		}

		if ($call->var instanceof Variable && $call->var->name === 'this') {
			$held = $this->held($call, $scope, Actor::PARENT);

			return $held === null || !$call instanceof MethodCall ? $held : array_map(
				static fn (Position $position): Position => $position->getScope() === null
					? $position->returnedBy($call)
					: $position,
				$held,
			);
		}

		$receivers = $this->classesOf($call->var, $scope);
		if ($receivers === []) {
			return $this->held($call, $scope, Actor::PARENT);
		}

		foreach ($receivers as $receiver) {
			if ($this->scopes->offersMethod($receiver, $call->name->toString())) {
				$callee = $this->callees->of($call, $scope);

				return $this->ofMember(
					$call,
					$call->var,
					$callee === null ? [null] : $this->given->of($callee, $scope),
					$scope,
					$depth,
				);
			}
		}

		$given = $this->classesOf($call, $scope);
		if ($given === []) {
			return null;
		}

		if (MemberActions::ofMethod($name) === Action::ADD) {
			$positions = $this->resolve($call->var, $scope, $depth);

			return $positions === null
				? null
				: $this->inside(
					$positions,
					self::namesOf($arguments[0] ?? $arguments['name'] ?? null, $scope)[0],
					$given,
					$scope,
				);
		}

		return preg_match('~^(?:set|add|end|else|reset)~', $name) === 1
			? $this->resolve($call->var, $scope, $depth)
			: null;
	}

	/**
	 * What a `foreach` gives its variable.
	 *
	 * @return list<Position>|null
	 */
	private function element(ArrayDimFetch $element, Scope $scope, int $depth): ?array
	{
		$collection = $element->var;
		$variable = $element->dim;
		if ($variable === null) {
			return null; // @codeCoverageIgnore an element holds its variable
		}

		if ($collection instanceof MethodCall && $collection->name instanceof Identifier) {
			$isNettes = MemberActions::isCollection($collection->name->toLowerString());
			$isOffered = false;
			foreach ($isNettes ? [] : $this->classesOf($collection->var, $scope) as $receiver) {
				$isOffered = $isOffered || $this->scopes->offersMethod($receiver, $collection->name->toString());
			}

			if ($isNettes || $isOffered) {
				$holders = $this->resolve($collection->var, $scope, $depth)
					?? ($isOffered ? $this->found($collection->var, $scope) : null);

				if ($holders === null) {
					return null;
				}

				foreach ($holders as $i => $holder) {
					if ($holder->isOwn() && $holder->getPath() === []) {
						$holders[$i] = $holder->startingAt(Position::EACH);
					}
				}

				return $this->inside($holders, null, $this->classesOf($variable, $scope), $scope);
			}
		}

		return $this->taken($variable, $collection, $scope);
	}

	/**
	 * A component taken from an array or another object holding several.
	 *
	 * @return list<Position>|null
	 */
	private function taken(Expr $taken, Expr $collection, Scope $scope): ?array
	{
		return $collection instanceof PropertyFetch
			&& $collection->var instanceof Variable
			&& $collection->var->name === 'this'
			? $this->held($taken, $scope, Actor::PARENT)
			: $this->found($taken, $scope);
	}

	/**
	 * A component the code has got without a sign of where it is attached.
	 *
	 * @return list<Position>|null null where it may be of a class that is no scope
	 */
	private function found(Expr $expr, Scope $scope): ?array
	{
		$positions = [];
		foreach ($this->classesOf($expr, $scope) as $class) {
			if (!$this->scopes->isScope($class)) {
				return null;
			}

			$positions[] = new Position($class, $this->actorFor($class, $scope));
		}

		return $positions === [] ? null : $positions;
	}

	/**
	 * What the code is for a component of the class, by the classes alone.
	 *
	 * @return Position::INSIDE|Actor::PARENT|Actor::ANYONE
	 */
	private function actorFor(ClassReflection $class, Scope $scope): string
	{
		if ($this->isOfScope($scope, $class)) {
			return Position::INSIDE;
		}

		foreach ($this->actorsOf($scope) as $actor) {
			if ($this->walk->isParent($actor, $class, $scope)) {
				return Actor::PARENT;
			}
		}

		return Actor::ANYONE;
	}

	/**
	 * What a method or a property of another component gives: a part of that component stays one.
	 *
	 * @param list<list<string|null>|null> $paths of the components it may be from the other one, null for one that may be no part of it
	 * @return list<Position>|null
	 */
	private function ofMember(Expr $given, Expr $holder, array $paths, Scope $scope, int $depth): ?array
	{
		$classes = $this->classesOf($given, $scope);
		if ($classes === []) {
			return null;
		}

		$holders = $this->resolve($holder, $scope, $depth) ?? $this->found($holder, $scope);
		$positions = [];
		foreach ($paths as $path) {
			if ($path === null) {
				$found = $this->found($given, $scope);
				if ($found === null) {
					return null;
				}

				$positions = [...$positions, ...$found];

				continue;
			}

			if ($holders === null) {
				return null;
			}

			foreach ($holders as $position) {
				$positions[] = $path === [] ? $position : $this->partOf($position, $path, $classes, $scope);
			}
		}

		return count($positions) > self::ALTERNATIVES ? null : self::distinct($positions);
	}

	/**
	 * @param non-empty-list<string|null> $path
	 * @param list<ClassReflection> $classes
	 */
	private function partOf(Position $holder, array $path, array $classes, Scope $scope): Position
	{
		$part = $this->walk->below($holder, $path, $scope);
		if ($part->getPath() !== [] && count($classes) === 1 && $this->scopes->isScope($classes[0])) {
			$part = $part->enter($classes[0], false);
		}

		$class = $part->getScope();
		if ($class === null || $class === $holder->getScope()) {
			return $part->givenBy($holder, $holder->getActor());
		}

		$actor = $holder->getActor() === Position::INSIDE && count($path) === 1 && $part->getPath() === []
			? Actor::PARENT
			: $this->actorFor($class, $scope);

		return $part->givenBy($holder, $this->isOfScope($scope, $class) ? Position::INSIDE : $actor);
	}

	/**
	 * What an override of a factory gets from the parent class's one.
	 *
	 * @return list<Position>|null
	 */
	private function parentFactory(StaticCall $call, Scope $scope): ?array
	{
		$class = $scope->getClassReflection();
		if (
			$class === null
			|| !$call->class instanceof Name
			|| $call->class->toLowerString() !== 'parent'
			|| !$call->name instanceof Identifier
		) {
			return null;
		}

		$name = ContainerLazyRead::childNameOfFactory($call->name->toString());

		return $name === null
			? null
			: $this->inside(
				[new Position($class, Position::INSIDE, [], [], true)],
				$name,
				$this->classesOf($call, $scope),
				$scope,
			);
	}

	/**
	 * Whether code of the class is the scope's own: of its class, a class above or below it.
	 */
	public static function isInside(?ClassReflection $actor, ClassReflection $scope): bool
	{
		return $actor !== null && ($actor->is($scope->getName()) || $scope->is($actor->getName()));
	}

	/**
	 * Whether the code is the scope's own; a template is where one of its renderers is.
	 */
	private function isOfScope(Scope $scope, ClassReflection $class): bool
	{
		foreach ($this->actorsOf($scope) as $actor) {
			if (self::isInside($actor, $class)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function actorsOf(Scope $scope): array
	{
		if ($this->templates->isTemplate($scope)) {
			return $this->templates->renderersOf($scope);
		}

		$actor = self::actorOf($scope);

		return $actor === null ? [] : [$actor];
	}

	/**
	 * The class the code acts for: the one a closure is bound to, else the one it is written in.
	 */
	public static function actorOf(Scope $scope): ?ClassReflection
	{
		$class = $scope->getClassReflection();
		if (!$scope->isInAnonymousFunction()) {
			return $class;
		}

		$bound = $scope->getType(new Variable('this'))->getObjectClassReflections();

		return count($bound) === 1 ? $bound[0] : $class;
	}

	private function isComponent(ClassReflection $class): bool
	{
		return $this->components[$class->getName()] ??= $class->is(IComponent::class);
	}

	/**
	 * @param list<Position> $positions
	 * @return list<Position>
	 */
	private static function distinct(array $positions): array
	{
		$distinct = [];
		foreach ($positions as $position) {
			$distinct[$position->describe()] ??= $position;
		}

		return array_values($distinct);
	}

}
