<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\Forms\Container;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\SentText;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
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

	public const UNFOLLOWED_TIP = 'Reads of what it adds are judged as if it was not added.';

	private const REACH_ONE = ' Reach the component under a constant name.';

	private const REACH_EACH = ' Loop over their names written in an array.';

	private bool $enabled;

	private ComponentScopes $scopes;

	private Positions $positions;

	private AccessJudge $judge;

	private Bindings $bindings;

	private Callees $callees;

	private HandedUses $uses;

	private Callbacks $callbacks;

	private ComponentChildren $children;

	private ScopeWalk $walk;

	private AccessWording $wording;

	private TemplateActors $templates;

	private ScopeUses $scopeUses;

	private VendorBoundary $boundary;

	private FileReplacement $replacement;

	/** @var array<string, true> the findings of the template analysed */
	private array $reported = [];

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
		Callbacks $callbacks,
		ComponentChildren $children,
		ScopeWalk $walk,
		AccessWording $wording,
		TemplateActors $templates,
		ScopeUses $scopeUses,
		array $firstPartyPaths,
		FileReplacement $replacement
	)
	{
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$guard->validate();
		$this->enabled = $enabled;
		$this->scopes = $scopes;
		$this->positions = $positions;
		$this->judge = $judge;
		$this->bindings = $bindings;
		$this->callees = $callees;
		$this->uses = $uses;
		$this->callbacks = $callbacks;
		$this->children = $children;
		$this->walk = $walk;
		$this->wording = $wording;
		$this->templates = $templates;
		$this->scopeUses = $scopeUses;
		$this->replacement = $replacement;
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [...ActionSites::NODES, FuncCall::class, New_::class, StaticCall::class, FileNode::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		// The FileNode a file starts with, the one node type here that is neither; a process may analyse a file again.
		if (!$node instanceof Expr && !$node instanceof Unset_) {
			$this->reported = [];

			return [];
		}

		$errors = $this->templates->isTemplate($scope)
			? $this->ofTemplate($node, $scope)
			: $this->ofCode($node, $scope);
		$this->scopeUses->emit($scope);

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function ofCode(Node $node, Scope $scope): array
	{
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
	 * What a template does is done by the classes rendering it, so nothing it reads is handed over.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function ofTemplate(Node $node, Scope $scope): array
	{
		$sites = ActionSites::of($node);
		foreach ($node instanceof Expr\CallLike ? ActionSites::arguments($node) : [] as $argument) {
			$sites = [...$sites, ...ActionSites::ofRead($argument)];
		}

		$tag = $node instanceof StaticCall ? $this->templates->nameOfTag($node) : null;
		if ($tag !== null) {
			$sites[] = new ActionSite(
				ActionSite::CHILD,
				Action::READ,
				new Variable(TemplateActors::RENDERER),
				'',
				true,
				$tag,
			);
		}

		$errors = [];
		foreach ($sites as $site) {
			foreach ($this->ofSite($site, $scope) as $error) {
				// Each context a template is rendered in is a clone of its code.
				$key = $node->getStartLine() . "\0" . $error->getMessage();
				if (!isset($this->reported[$key])) {
					$this->reported[$key] = true;
					$errors[] = $error;
				}
			}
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
		if ($positions === [] || $this->isReadLater($site, $scope)) {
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
					($place->getPath() === [] && ($action === null || $site->getKind() === ActionSite::CHILD))
						|| ($action === null && $place->isGiven())
						? null
						: $action ?? Action::READ,
					$added,
				);
			}
		}

		foreach ($violations as $violation) {
			if ($violation !== null) {
				return [$this->error($violation, $site, in_array(null, $violations, true), $scope)];
			}
		}

		$error = $this->ofInherited($site, $places, $scope) ?? $this->ofUnfollowed($site, $positions, $scope);

		return $error === null ? [] : [$error];
	}

	/**
	 * An add to a component of the object the code runs on that no read of the component sees.
	 *
	 * @param list<Position> $positions
	 */
	private function ofUnfollowed(ActionSite $site, array $positions, Scope $scope): ?IdentifierRuleError
	{
		if ($site->getAction() !== Action::ADD) {
			return null;
		}

		if (!$this->mayHoldForms($site->getReceiver(), $scope)) {
			return null;
		}

		$start = $this->startOf($positions, $scope);
		if ($start === null) {
			return null;
		}

		$actor = $this->actor($scope);

		return RuleErrorBuilder::message(sprintf(
			$start === Position::UNNAMED
				? '%s adds to a component of a name that is not constant, which the analysis does not follow.'
				: '%s adds to each component of %1$s, which the analysis does not follow.',
			$actor,
		))
			->identifier(AccessWording::PREFIX . 'changeNotFollowed')
			->tip(self::UNFOLLOWED_TIP . ($start === Position::UNNAMED ? self::REACH_ONE : self::REACH_EACH))
			->build();
	}

	/**
	 * @param list<Position> $positions
	 * @return Position::UNNAMED|Position::EACH|null
	 */
	private function startOf(array $positions, Scope $scope): ?string
	{
		$start = null;
		foreach ($positions as $position) {
			if ($start !== Position::UNNAMED && $position->isFree()) {
				$start = $this->positions->startOf($position, $scope) ?? $start;
			}
		}

		return $start;
	}

	/**
	 * Whether the expression may be a form or a container of one, the components whose reads are certain.
	 */
	private function mayHoldForms(Expr $expr, Scope $scope): bool
	{
		foreach ($this->positions->classesOf($expr, $scope) as $class) {
			if ($class->is(Container::class)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the site reads a component into a variable whose uses are judged instead.
	 */
	private function isReadLater(ActionSite $site, Scope $scope): bool
	{
		$read = $site->getRead();

		return $read !== null
			&& JudgedReadNodeVisitor::assignedTo($read) !== null
			&& !$this->templates->isTemplate($scope)
			&& $this->bindings->at($scope)->isReadLater($site);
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
				$positions = $this->positions->inside($positions, $name, [], $scope);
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
				$scope,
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
		$class = Positions::actorOf($scope);
		if (($action !== Action::REMOVE && $action !== Action::CHANGE) || $class === null || count($positions) !== 1) {
			return null;
		}

		$path = $positions[0]->getPath();
		if (!$positions[0]->isOwn() || $path === [] || in_array(null, $path, true)) {
			return null;
		}

		$definer = $this->definerOf($class, $path, $scope);
		$parent = $class->getParentClass();
		if ($definer === null || $parent === null) {
			return null;
		}

		$this->scopeUses->note($parent, Actor::SUBCLASS, $action, $path);
		if ($this->scopes->allows($parent, Actor::SUBCLASS, $action, $path)) {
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
			->identifier(AccessWording::PREFIX . 'subclass' . ucfirst($action))
			->tip($this->wording->tip($definer, Actor::SUBCLASS, $action, $path))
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
				$error = $position->isFree()
					? $this->ofCallback($call, $index, $position, $scope)
						?? $this->ofUnfollowedHandOver($call, $index, $argument, $position, $scope)
					: $this->ofHandOver($call, $index, $position, $scope);
				if ($error !== null) {
					$errors[] = $error;

					break;
				}
			}
		}

		return $errors;
	}

	/**
	 * A component handing a part of its own to a callable given to it.
	 *
	 * @param int|string $index
	 */
	private function ofCallback(
		Expr\CallLike $call,
		$index,
		Position $position,
		Scope $scope
	): ?IdentifierRuleError
	{
		$holder = $position->getScope() ?? Positions::actorOf($scope);
		if (
			$holder === null
			|| !$this->scopes->isScope($holder)
			|| !$this->callbacks->isGiven($call, $index, $scope)
		) {
			return null;
		}

		$path = $position->getPath();
		if ($position->getScope() === null) {
			$function = $scope->getFunction();
			$path = [
				$function === null ? null : ContainerLazyRead::childNameOfFactory($function->getName()),
				...$path,
			];
		}

		if ($path === []) {
			return null;
		}

		$this->scopeUses->note($holder, Actor::PARENT, null, $path);
		foreach ([Action::ADD, Action::REMOVE, Action::CHANGE] as $action) {
			if (!$this->scopes->allows($holder, Actor::PARENT, $action, $path)) {
				return $this->opaque(
					new Violation($holder, Actor::PARENT, $action, $path, false),
					'a callable',
					$scope,
				);
			}
		}

		return null;
	}

	/**
	 * A component of the object the code runs on handed to code adding to it, which no read of the component sees: the
	 * add is reported at the end of the run, one of code that is not first-party here.
	 *
	 * @param int|string $index
	 */
	private function ofUnfollowedHandOver(
		Expr\CallLike $call,
		$index,
		Expr $argument,
		Position $position,
		Scope $scope
	): ?IdentifierRuleError
	{
		if ($position->getStart() === null && $position->getGetter() === null) {
			return null;
		}

		$callee = $this->callees->of($call, $scope);
		$taken = $callee === null ? null : self::typeOfParameter($callee, $index);
		$form = new ObjectType(Container::class);
		$start = $callee === null ? null : $this->positions->startOf($position, $scope);
		if ($callee === null || $start === null) {
			return null;
		}

		$classes = $taken === null ? [] : TypeCombinator::removeNull($taken)->getObjectClassReflections();
		$entered = count($classes) === 1 ? $this->positions->entered($position, $classes[0], $scope) : $position;
		if (!$entered->isFree()) {
			return $this->ofHandOver($call, $index, $entered, $scope);
		}

		if (
			$form->isSuperTypeOf($scope->getType($argument))->no()
			|| ($taken !== null && $form->isSuperTypeOf($taken)->no())
		) {
			return null;
		}

		$error = null;
		foreach ($this->uses->of($callee, $index, $scope) as $use) {
			$site = $use->getSite();
			$adder = $use->getCallee();
			$file = $adder === null ? null : $adder->getFile();
			if ($use->getAction() !== Action::ADD || $site === null || $adder === null || $file === null) {
				continue;
			}

			if ($this->boundary->isFirstParty($file)) {
				if ($scope instanceof DependencyTracker && $file !== $scope->getFile()) {
					$scope->trackValueDependency(HandedAddValueExtension::class, $file);
				}

				$this->emitUnfollowed($scope, [
					$this->replacement->toProject($file),
					$site->getReceiver()->getStartLine(),
					$adder->describeDeclared(),
					$this->code($scope),
					$start,
				]);

				continue;
			}

			$error ??= RuleErrorBuilder::message(sprintf(
				$start === Position::UNNAMED
					? '%s hands a component of a name that is not constant to %s, which adds to it, and the analysis does not follow it.'
					: '%s hands each of its components to %s, which adds to it, and the analysis does not follow it.',
				$this->actor($scope),
				$callee->describe(),
			))
				->identifier(AccessWording::PREFIX . 'changeNotFollowed')
				->tip(self::UNFOLLOWED_TIP . ($start === Position::UNNAMED ? self::REACH_ONE : self::REACH_EACH))
				->build();
		}

		return $error;
	}

	/**
	 * @param array{string, int, string, string, string} $add
	 */
	private function emitUnfollowed(Scope $scope, array $add): void
	{
		if ($scope instanceof CollectedDataEmitter) {
			$scope->emitCollectedData(UnfollowedAddCollector::class, SentText::encode($add));
		}
	}

	/**
	 * @param int|string $index
	 */
	private static function typeOfParameter(Callee $callee, $index): ?Type
	{
		$class = $callee->getClass();
		if ($class === null || !$class->hasNativeMethod($callee->getName())) {
			return null;
		}

		foreach ($class->getNativeMethod($callee->getName())->getVariants()[0]->getParameters() as $i => $parameter) {
			if ($i === $index || $parameter->getName() === $index) {
				return $parameter->getType();
			}
		}

		return null;
	}

	/**
	 * The function or method the code is written in, else its class or file.
	 */
	private function code(Scope $scope): string
	{
		$function = $scope->getFunction();
		$class = Positions::actorOf($scope);

		return $class === null || $function === null
			? $this->actor($scope)
			: $class->getDisplayName() . '::' . $function->getName() . '()';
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
		$found = null;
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

			$violation = $this->judge->violation($this->walk->below($position, $use->getPath(), $scope), $action);
			if ($violation !== null) {
				$found ??= $this->handed($violation, $position, $name, $use, $scope);
			}
		}

		if ($own) {
			return $found;
		}

		foreach ($uses as $use) {
			if ($use->getAction() !== null) {
				continue;
			}

			$below = $this->walk->below($position, $use->getPath(), $scope);
			$this->judge->unseen($below);
			foreach ([Action::ADD, Action::REMOVE, Action::CHANGE] as $action) {
				$violation = $this->judge->violation($below, $action);
				if ($violation !== null) {
					$found ??= $this->opaque($violation, $name, $scope);
				}
			}
		}

		if ($found !== null) {
			return $found;
		}

		$violation = $uses === [] && !$position->isGiven() ? $this->judge->violation($position, Action::READ) : null;

		return $violation === null ? null : $this->handed($violation, $position, $name, null, $scope);
	}

	private function error(Violation $violation, ActionSite $site, bool $possibly, Scope $scope): IdentifierRuleError
	{
		$path = $violation->getPath();
		$class = $violation->getScope()->getDisplayName();
		$actor = $this->actor($scope);
		$message = $violation->isCrossing()
			? sprintf('%s reads %s', $actor, AccessWording::place($path, $class))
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
				? sprintf('adds a component to %s', AccessWording::place(AccessWording::knownPath($path), $class))
				: sprintf("adds '%s' to %s", implode('-', $path), $class);
		}

		if ($action === Action::REMOVE) {
			return in_array(null, $path, true)
				? sprintf('removes a component from %s', AccessWording::place(AccessWording::knownPath($path), $class))
				: sprintf("removes '%s' from %s", implode('-', $path), $class);
		}

		if ($action === Action::HANDLE) {
			return sprintf('handles %s of %s', $site->getMember(), AccessWording::place($path, $class));
		}

		if ($site->getKind() === ActionSite::CHILD) {
			return sprintf('reads %s', AccessWording::place($path, $class));
		}

		return $site->getKind() === ActionSite::PROPERTY
			? sprintf(
				'%s $%s of %s',
				$action === null || $action === Action::READ ? 'reads' : 'writes',
				$site->getMember(),
				AccessWording::place($path, $class),
			)
			: sprintf('calls %s() on %s', $site->getMember(), AccessWording::place($path, $class));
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
			? AccessWording::place($violation->getPath(), $class)
			: AccessWording::place($position->getPath(), $holder->getDisplayName());
		$message = sprintf(
			'%s hands %s to %s',
			$this->actor($scope),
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
			$this->actor($scope),
			AccessWording::place($violation->getPath(), $violation->getScope()->getDisplayName()),
			$callee,
		))
			->identifier(AccessWording::PREFIX . 'outsideActionOpaque')
			->tip(
				$this->wording->tip(
					$violation->getScope(),
					$violation->getActor(),
					'add|remove|change',
					$violation->getPath(),
				),
			)
			->build();
	}

	private function build(Violation $violation, string $message, bool $possibly, string $action): IdentifierRuleError
	{
		return RuleErrorBuilder::message($message)
			->identifier(AccessWording::PREFIX . ($possibly ? 'possiblyOutsideAction' : 'outside' . ucfirst($action)))
			->tip($this->wording->tip($violation->getScope(), $violation->getActor(), $action, $violation->getPath()))
			->build();
	}

	private function actor(Scope $scope): string
	{
		if ($this->templates->isTemplate($scope)) {
			return 'The template';
		}

		$class = Positions::actorOf($scope);
		if ($class !== null) {
			return $class->getDisplayName();
		}

		$function = $scope->getFunction();

		return $function === null
			? 'The script ' . basename($this->replacement->toProject($scope->getFile()))
			: $function->getName() . '()';
	}

}
