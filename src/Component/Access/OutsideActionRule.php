<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function basename;
use function count;
use function implode;
use function in_array;
use function sprintf;
use function strlen;
use function substr;
use function ucfirst;

/**
 * Code around a component adding, removing, changing, writing, reading or handling what is inside it, where the class
 * does not allow it by `@orisai-nette-component-scope`.
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class OutsideActionRule implements MultipleNodeTypesRule
{

	private const PREFIX = 'orisai.nette.component.';

	private bool $enabled;

	private ComponentScopes $scopes;

	private Positions $positions;

	private AccessJudge $judge;

	private Bindings $bindings;

	private Callees $callees;

	private HandedUses $uses;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private VendorBoundary $boundary;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ComponentScopes $scopes,
		Positions $positions,
		AccessJudge $judge,
		Bindings $bindings,
		Callees $callees,
		HandedUses $uses,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		array $firstPartyPaths
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->scopes = $scopes;
		$this->positions = $positions;
		$this->judge = $judge;
		$this->bindings = $bindings;
		$this->callees = $callees;
		$this->uses = $uses;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [...ActionSites::NODES, FuncCall::class, New_::class, StaticCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// A template's actions are judged for the component rendering it, not here.
		if (!$this->enabled || substr($scope->getFile(), -6) === '.latte') {
			return [];
		}

		$sites = ActionSites::of($node);
		$arguments = [];
		foreach ($node instanceof Expr\CallLike ? ActionSites::arguments($node) : [] as $position => $argument) {
			if (ActionSites::mayRead($argument) && !($argument instanceof Variable && $argument->name === 'this')) {
				$arguments[$position] = $argument;
			}
		}

		$errors = [];
		foreach ($sites as $site) {
			$errors = [...$errors, ...$this->ofSite($site, $scope)];
		}

		if ($node instanceof Expr\CallLike && $arguments !== []) {
			$errors = [...$errors, ...$this->ofArguments($node, $arguments, $scope)];
		}

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function ofSite(ActionSite $site, Scope $scope): array
	{
		$receiver = $site->getReceiver();
		$action = $site->getAction();
		if ($receiver instanceof Variable && $receiver->name === 'this') {
			if ($action === Action::READ ? !self::isDeep($site, $scope) : !in_array(
				$action,
				[Action::REMOVE, Action::CHANGE],
				true,
			)) {
				return [];
			}
		}

		$positions = $this->positionsOf($receiver, $scope);
		if ($positions === []) {
			return [];
		}

		$added = $this->addedTo($site, $scope);
		$places = [];
		$violations = [];
		foreach ($positions as $position) {
			$holder = $position->getScope();
			if ($holder !== null && $position->getPath() === [] && $this->offers($holder, $site)) {
				$violations[] = $this->judge->violation($position, null);

				continue;
			}

			foreach ($this->placesOf($site, $position, $scope) as $place) {
				$places[] = $place;
				$violations[] = $this->judge->violation(
					$place,
					$place->getPath() === [] && ($action === null || $site->getKind() === ActionSite::CHILD)
						? null
						: $action ?? Action::READ,
					$added,
				);
			}
		}

		foreach ($violations as $violation) {
			if ($violation !== null) {
				return $this->bindings->at($scope)->isReadLater($site)
					? []
					: [$this->error($violation, $site, in_array(null, $violations, true), $scope)];
			}
		}

		$error = $this->ofInherited($site, $places, $scope);

		return $error === null ? [] : [$error];
	}

	/**
	 * Whether the read of a child of `$this` goes on into the child.
	 */
	private static function isDeep(ActionSite $site, Scope $scope): bool
	{
		return $site->getKind() === ActionSite::CHILD
			&& $site->getName() !== null
			&& count(Positions::namesOf($site->getName(), $scope)) > 1;
	}

	/**
	 * @return list<Position>
	 */
	private function positionsOf(Expr $expr, Scope $scope): array
	{
		return ActionSites::mayRead($expr) ? $this->positions->of($expr, $scope) : [];
	}

	/**
	 * Whether the member is one the class of the component declares itself.
	 */
	private function offers(ClassReflection $class, ActionSite $site): bool
	{
		if ($site->getMember() === '') {
			return false;
		}

		return $site->getKind() === ActionSite::PROPERTY
			? $this->scopes->offersProperty($class, $site->getMember())
			: $this->scopes->offersMethod($class, $site->getMember());
	}

	/**
	 * The components the site acts on, given its receiver's position.
	 *
	 * @return list<Position>
	 */
	private function placesOf(ActionSite $site, Position $position, Scope $scope): array
	{
		if ($site->isNamed()) {
			return $this->named([$position], $site, $scope);
		}

		return [$site->getKind() === ActionSite::CHILD ? $position->place() : $position];
	}

	/**
	 * @param list<Position> $positions
	 * @return list<Position>
	 */
	private function named(array $positions, ActionSite $site, Scope $scope): array
	{
		$names = Positions::namesOf($site->getName(), $scope);
		if ($site->getAction() !== Action::READ) {
			foreach ($names as $name) {
				$positions = $this->positions->inside($positions, $name, [], $scope->getClassReflection());
			}

			return $positions;
		}

		$read = $site->getReceiver();
		foreach ($names as $name) {
			$read = new Expr\ArrayDimFetch(
				$read,
				$name === null ? $site->getName() : new Node\Scalar\String_($name),
			);
			$positions = $this->positions->inside(
				$positions,
				$name,
				$this->positions->classesOf($read, $scope),
				$scope->getClassReflection(),
			);
		}

		return $positions;
	}

	private function addedTo(ActionSite $site, Scope $scope): ?ClassReflection
	{
		$added = $site->getAdded();
		$classes = $added === null ? [] : $this->positions->classesOf($added, $scope);

		return count($classes) === 1 ? $classes[0] : null;
	}

	/**
	 * A subclass removing or changing what its parent class defines.
	 *
	 * @param list<Position> $positions
	 */
	private function ofInherited(ActionSite $site, array $positions, Scope $scope): ?IdentifierRuleError
	{
		$action = $site->getAction();
		$class = $scope->getClassReflection();
		if (($action !== Action::REMOVE && $action !== Action::CHANGE) || $class === null || count($positions) !== 1) {
			return null;
		}

		$path = $positions[0]->getPath();
		if (!$positions[0]->isOwn() || $path === [] || in_array(null, $path, true)) {
			return null;
		}

		$definer = $this->definerOf($class, $path, $scope);
		$parent = $class->getParentClass();
		if ($definer === null || $parent === null || $this->scopes->allows($parent, Actor::SUBCLASS, $action, $path)) {
			return null;
		}

		$written = implode('-', $path);

		return RuleErrorBuilder::message(sprintf(
			$action === Action::REMOVE
				? "%s removes '%s', which its parent class %s defines."
				: "%s calls %s() on '%s', which its parent class %s defines.",
			...($action === Action::REMOVE
				? [$class->getDisplayName(), $written, $definer->getDisplayName()]
				: [$class->getDisplayName(), $site->getMember(), $written, $definer->getDisplayName()]),
		))
			->identifier(self::PREFIX . 'subclass' . ucfirst($action))
			->tip($this->tip($definer, Actor::SUBCLASS, $action, $path))
			->build();
	}

	/**
	 * The class above whose own factory or constructor gives the component.
	 *
	 * @param non-empty-list<string> $path
	 */
	private function definerOf(ClassReflection $class, array $path, Scope $scope): ?ClassReflection
	{
		$factory = 'createComponent' . ucfirst($path[0]);
		$parent = $class->getParentClass();
		if ($parent === null || !$this->scopes->isScope($parent)) {
			return null;
		}

		$definer = $parent;
		if ($parent->hasNativeMethod($factory)) {
			$definer = $parent->getNativeMethod($factory)->getDeclaringClass();
			$function = $scope->getFunction();
			if (
				$class->getNativeMethod($factory)->getDeclaringClass()->getName() === $class->getName()
				&& ($function === null || $function->getName() !== $class->getNativeMethod($factory)->getName())
			) {
				return null;
			}
		}

		$answer = $this->children->exactChildOf($definer->getName(), implode('-', $path));
		if ($answer === null) {
			return null;
		}

		$answer->track($scope);

		return $answer->getPresence() === Certainty::HAPPENS ? $definer : null;
	}

	/**
	 * @param array<int|string, Expr> $arguments
	 * @return list<IdentifierRuleError>
	 */
	private function ofArguments(Expr\CallLike $call, array $arguments, Scope $scope): array
	{
		$errors = [];
		foreach ($arguments as $index => $argument) {
			foreach ($this->positionsOf($argument, $scope) as $position) {
				if ($position->isFree()) {
					continue;
				}

				$error = $this->ofHandOver($call, $index, $position, $scope);
				if ($error !== null) {
					$errors[] = $error;

					break;
				}
			}
		}

		return $errors;
	}

	/**
	 * @param int|string $index
	 */
	private function ofHandOver(Expr\CallLike $call, $index, Position $position, Scope $scope): ?IdentifierRuleError
	{
		if (
			$call instanceof MethodCall
			&& $call->name instanceof Node\Identifier
			&& $call->name->toLowerString() === 'removecomponent'
		) {
			return null;
		}

		$own = $position->getPath() === [];
		$callee = $this->callees->of($call, $scope);
		$name = $callee === null ? null : $callee->describe();
		$crossing = $this->judge->violation($position, null);
		if ($crossing !== null) {
			return $this->handed($crossing, $position, $name, null, $scope);
		}

		$scopeClass = $position->getScope();
		$calledClass = $callee === null ? null : $callee->getClass();
		$isScopesOwn = $scopeClass !== null && $calledClass !== null && $calledClass->is($scopeClass->getName());
		$uses = $callee === null
			? [HandedUse::unseen()]
			: ($isScopesOwn ? [] : $this->uses->of($callee, $index, $scope));
		foreach ($uses as $use) {
			$action = $use->getAction();
			$site = $use->getSite();
			if (
				$action === null
				|| (
					$site !== null
					&& $scopeClass !== null
					&& count($position->getPath()) + count($use->getPath()) <= ($site->isNamed() ? 1 : 0)
					&& $this->offers($scopeClass, $site)
				)
			) {
				continue;
			}

			$violation = $this->judge->violation($this->below($position, $use->getPath()), $action);
			if ($violation !== null) {
				return $this->handed($violation, $position, $name, $use, $scope);
			}
		}

		if ($own) {
			return null;
		}

		foreach ($uses as $use) {
			if ($use->getAction() !== null) {
				continue;
			}

			foreach ([Action::ADD, Action::REMOVE, Action::CHANGE] as $action) {
				$violation = $this->judge->violation($this->below($position, $use->getPath()), $action);
				if ($violation !== null) {
					return $this->opaque($violation, $name, $scope);
				}
			}
		}

		$violation = $uses === [] ? $this->judge->violation($position, Action::READ) : null;

		return $violation === null ? null : $this->handed($violation, $position, $name, null, $scope);
	}

	/**
	 * The position of a path below another, by the classes the component tree knows.
	 *
	 * @param list<string|null> $path
	 */
	private function below(Position $position, array $path): Position
	{
		foreach ($path as $name) {
			$position = $position->down($name);
			$scope = $position->getScope();
			$known = $scope === null || in_array(null, $position->getPath(), true)
				? null
				: $this->children->childOf($scope->getName(), implode('-', $position->getPath()));
			foreach ($known === null ? [] : $known->getClasses() as $class) {
				$child = $this->reflectionProvider->hasClass($class)
					? $this->reflectionProvider->getClass($class)
					: null;
				if ($child !== null && $this->scopes->isScope($child)) {
					$position = $position->enter($child, false);

					break;
				}
			}
		}

		return $position;
	}

	private function error(Violation $violation, ActionSite $site, bool $possibly, Scope $scope): IdentifierRuleError
	{
		$path = $violation->getPath();
		$class = $violation->getScope()->getDisplayName();
		$actor = self::actor($scope);
		$message = $violation->isCrossing()
			? sprintf('%s reads %s', $actor, self::place($path, $class))
			: $actor . ' ' . self::describe($site, $path, $class);

		return $this->build($violation, $message . ', which does not allow it.', $possibly, $violation->getAction());
	}

	/**
	 * What the site does, e.g. `calls setDefaults() on 'form' of OrderControl`.
	 *
	 * @param list<string|null> $path
	 */
	private static function describe(ActionSite $site, array $path, string $class): string
	{
		$action = $site->getAction();
		if ($action === Action::ADD) {
			return in_array(null, $path, true)
				? sprintf('adds a component to %s', self::place(self::knownPath($path), $class))
				: sprintf("adds '%s' to %s", implode('-', $path), $class);
		}

		if ($action === Action::REMOVE) {
			return in_array(null, $path, true)
				? sprintf('removes a component from %s', self::place(self::knownPath($path), $class))
				: sprintf("removes '%s' from %s", implode('-', $path), $class);
		}

		if ($action === Action::HANDLE) {
			return sprintf('handles %s of %s', $site->getMember(), self::place($path, $class));
		}

		if ($site->getKind() === ActionSite::CHILD) {
			return sprintf('reads %s', self::place($path, $class));
		}

		return $site->getKind() === ActionSite::PROPERTY
			? sprintf(
				'%s $%s of %s',
				$action === null || $action === Action::READ ? 'reads' : 'writes',
				$site->getMember(),
				self::place($path, $class),
			)
			: sprintf('calls %s() on %s', $site->getMember(), self::place($path, $class));
	}

	private function handed(
		Violation $violation,
		Position $position,
		?string $callee,
		?HandedUse $use,
		Scope $scope
	): IdentifierRuleError
	{
		$class = $violation->getScope()->getDisplayName();
		$site = $use === null ? null : $use->getSite();
		$holder = $position->getScope();
		$handed = $site === null || $holder === null
			? self::place($violation->getPath(), $class)
			: self::place($position->getPath(), $holder->getDisplayName());
		$message = sprintf(
			'%s hands %s to %s',
			self::actor($scope),
			$handed,
			$callee ?? 'a call the analysis does not read',
		);
		if ($site === null) {
			$message .= sprintf(', but %s does not allow reading it.', $violation->getPath() === [] ? $handed : $class);
		} else {
			$done = self::describe($site, $violation->getPath(), $class);
			$onIt = ' on ' . $handed;
			if (substr($done, -strlen($onIt)) === $onIt) {
				$done = substr($done, 0, -strlen($onIt)) . ' on it';
			}

			$message .= sprintf(', which %s, but %s does not allow it.', $done, $class);
		}

		return $this->build($violation, $message, false, $violation->getAction());
	}

	private function opaque(Violation $violation, ?string $callee, Scope $scope): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			$callee === null
				? '%s hands %s to a call the analysis does not read.'
				: '%s hands %s to %s, whose use of it the analysis does not read.',
			self::actor($scope),
			self::place($violation->getPath(), $violation->getScope()->getDisplayName()),
			$callee,
		))
			->identifier(self::PREFIX . 'outsideActionOpaque')
			->tip(
				$this->tip($violation->getScope(), $violation->getActor(), 'add|remove|change', $violation->getPath()),
			)
			->build();
	}

	private function build(Violation $violation, string $message, bool $possibly, string $action): IdentifierRuleError
	{
		return RuleErrorBuilder::message($message)
			->identifier(self::PREFIX . ($possibly ? 'possiblyOutsideAction' : 'outside' . ucfirst($action)))
			->tip($this->tip($violation->getScope(), $violation->getActor(), $action, $violation->getPath()))
			->build();
	}

	/**
	 * @param list<string|null> $path
	 */
	private function tip(ClassReflection $class, string $actor, string $action, array $path): string
	{
		$class = $class->isAnonymous() ? $class->getParentClass() ?? $class : $class;
		$known = self::knownPath($path);
		$tag = ScopeTag::Name . ' ' . $actor . ' ' . $action . ($known === [] ? '' : ' ' . implode('-', $known));
		$file = $class->getFileName();

		return $file !== null && $this->boundary->isFirstParty($file)
			? sprintf('Add a method to %s, or allow it there by %s.', $class->getDisplayName(), $tag)
			: sprintf('Allow it by %s on %s in a PHPStan stub file.', $tag, $class->getDisplayName());
	}

	/**
	 * @param list<string|null> $path
	 * @return list<string> the names before the first one not known
	 */
	private static function knownPath(array $path): array
	{
		$known = [];
		foreach ($path as $name) {
			if ($name === null) {
				break;
			}

			$known[] = $name;
		}

		return $known;
	}

	/**
	 * @param list<string|null> $path
	 */
	private static function place(array $path, string $class): string
	{
		if ($path === []) {
			return $class;
		}

		return in_array(null, $path, true)
			? sprintf('a component inside %s', self::place(self::knownPath($path), $class))
			: sprintf("'%s' of %s", implode('-', $path), $class);
	}

	private static function actor(Scope $scope): string
	{
		$class = $scope->getClassReflection();
		if ($class !== null) {
			return $class->getDisplayName();
		}

		$function = $scope->getFunction();

		return $function === null ? 'The script ' . basename($scope->getFile()) : $function->getName() . '()';
	}

}
