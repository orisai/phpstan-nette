<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\ComponentAddValues;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\PackageType;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_merge;
use function array_unshift;
use function count;
use function implode;
use function in_array;
use function sprintf;
use function strtolower;
use function substr;

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class ComponentExistenceRule implements MultipleNodeTypesRule
{

	public const FORMS_CONTAINER = 'Nette\Forms\Container';

	private const SUBCLASS = 'a subclass may declare its factory';

	private bool $enabled;

	private AttachmentTracer $tracer;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private ComponentAdds $adds;

	private bool $project;

	public function __construct(
		ConfigurationGuard $guard,
		AttachmentTracer $tracer,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		ComponentAdds $adds,
		PackageType $packageType,
		bool $enabled
	)
	{
		$guard->validate();
		$this->tracer = $tracer;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->adds = $adds;
		$this->project = $packageType->get() === PackageType::PROJECT;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function getNodeTypes(): array
	{
		return [ArrayDimFetch::class, MethodCall::class, Isset_::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// A template's reads are the Latte area's: it reads the component area only through Component\Shape.
		if (!$this->enabled || substr($scope->getFile(), -6) === '.latte') {
			return [];
		}

		if ($node instanceof Isset_) {
			$errors = [];
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && $var->dim !== null) {
					$errors = array_merge($errors, $this->check($var->var, $var->dim, 'isset()', $scope));
				}
			}

			return $errors;
		}

		if (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& strtolower($node->name->toString()) === 'offsetexists'
			&& !$node->isPartialFunctionApplication()
			&& isset($node->getArgs()[0])
			&& !$node->getArgs()[0]->unpack
		) {
			return $this->check($node->var, $node->getArgs()[0]->value, 'offsetExists()', $scope);
		}

		if ($node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true) {
			return [];
		}

		$read = self::read($node);
		if ($read === null) {
			return [];
		}

		[$receiver, $nameExpr, $throw] = $read;
		if ($throw !== null && !$scope->getType($throw)->isTrue()->yes()) {
			return [];
		}

		if (
			$node instanceof ArrayDimFetch
			&& ($scope->isInExpressionAssign($node) || $scope->isUndefinedExpressionAllowed($node))
		) {
			return [];
		}

		if ($this->guarded($receiver, $nameExpr, $scope)) {
			return [];
		}

		$names = $scope->getType($nameExpr)->getConstantStrings();
		if (count($names) !== 1) {
			return [];
		}

		$name = $names[0]->getValue();
		$classes = $this->containerClasses(
			$receiver,
			$node instanceof MethodCall && $node->name instanceof Identifier ? $node->name->toString() : 'offsetGet',
			$scope,
		);
		if ($classes === null) {
			return [];
		}

		$segments = ComponentPath::split($name);
		foreach ($segments as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return [
					RuleErrorBuilder::message(
						sprintf("Component path '%s' has an invalid segment '%s'.", $name, $segment),
					)
						->identifier('orisai.nette.component.shapeInvalidComponentName')
						->tip('A component name must be a non-empty alphanumeric string.')
						->build(),
				];
			}
		}

		$judged = $this->judged($receiver, $name, $classes, $scope);
		if ($judged === null || $judged[0] === Certainty::HAPPENS) {
			return [];
		}

		[$presence, $reasons] = $judged;
		$owner = $receiver instanceof Variable && $receiver->name === 'this' && $scope->isInClass()
			? $scope->getClassReflection()->getName()
			: implode('|', $classes);

		return [$this->error($name, $owner, $presence, $reasons)];
	}

	// An existence check whose answer the tree proves: the child is held after the check's lazy read on every path (a
	// factory makes it so), or no path holds it on a closed container.

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function check(Expr $receiver, Expr $nameExpr, string $spelling, Scope $scope): array
	{
		$names = $scope->getType($nameExpr)->getConstantStrings();
		$classes = count($names) === 1 ? $this->containerClasses($receiver, 'offsetExists', $scope) : null;
		if ($classes === null) {
			return [];
		}

		$name = $names[0]->getValue();
		$judged = $this->observed($receiver, $name, $scope)
			?? $this->classLevel($receiver, $name, $classes, $scope);
		if (
			$judged === null
			|| (
				$judged[0] !== Certainty::HAPPENS
				&& (
					$judged[0] !== Certainty::NEVER
					|| $judged[1] !== []
				)
			)
		) {
			return [];
		}

		$owner = $receiver instanceof Variable && $receiver->name === 'this' && $scope->isInClass()
			? $scope->getClassReflection()->getName()
			: implode('|', $classes);
		$exists = $judged[0] === Certainty::HAPPENS;

		return [
			RuleErrorBuilder::message(
				sprintf(
					"Component '%s' in %s %s exists on %s.",
					$name,
					$spelling,
					$exists ? 'always' : 'never',
					$owner,
				),
			)
				->identifier('orisai.nette.component.constantExistenceCheck')
				->tip(
					$exists
						? 'The check runs the factory itself, so it holds the component afterwards on every path.'
						: 'No path holds it here, and no factory creates it.',
				)
				->build(),
		];
	}

	// isset() of the read, or a non-throwing read compared with null or checked by instanceof, around the read or before
	// it with an early return: PHPStan's own narrowing of the scope.
	private function guarded(Expr $receiver, Expr $nameExpr, Scope $scope): bool
	{
		if ($scope->hasExpressionType(new ArrayDimFetch($receiver, $nameExpr))->yes()) {
			return true;
		}

		$check = new MethodCall(
			$receiver,
			new Identifier('getComponent'),
			[new Arg($nameExpr), new Arg(new ConstFetch(new Name('false')))],
		);

		return $scope->hasExpressionType($check)->yes() && $scope->getType($check)->isNull()->no();
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 */
	private function error(string $name, string $owner, string $presence, array $reasons): IdentifierRuleError
	{
		$factory = ContainerLazyRead::factoryMethodFor(ComponentPath::split($name)[0]);
		$guard = "Check isset(\$container['$name']) before reading it.";
		if ($presence === Certainty::NEVER && $reasons === []) {
			return RuleErrorBuilder::message(sprintf("Component '%s' does not exist on %s.", $name, $owner))
				->identifier('orisai.nette.component.noSuchComponent')
				->tip(
					$factory === null
						? 'Nette resolves no factory for a capitalised name, and no path holds it here.'
						: sprintf('No path holds it here, and %s declares no %s().', $owner, $factory),
				)
				->build();
		}

		$why = $reasons === []
			? 'It is added on some paths only.'
			: 'The container may hold children the analysis does not name: ' . implode('; ', $reasons) . '.';

		return RuleErrorBuilder::message(sprintf("Component '%s' may not exist on %s.", $name, $owner))
			->identifier('orisai.nette.component.possiblyNoSuchComponent')
			->tip($why . ' ' . $guard)
			->build();
	}

	// The class answers first: a child it holds after the read on every path is there whatever the body did, and only
	// a read it does not prove asks the trace of the body holding it, which is the costlier answer.

	/**
	 * @param list<string> $classes
	 * @return array{Certainty::*, list<string>}|null
	 */
	private function judged(Expr $receiver, string $name, array $classes, Scope $scope): ?array
	{
		$class = $this->classLevel($receiver, $name, $classes, $scope);
		if ($class !== null && $class[0] === Certainty::HAPPENS) {
			return $class;
		}

		return $this->observed($receiver, $name, $scope) ?? $class;
	}

	// What the trace of the body holding the read found the receiver holding there, unless the receiver is $this and
	// the body did not add the child itself: the class answers that.

	/**
	 * @return array{Certainty::*, list<string>}|null
	 */
	private function observed(Expr $receiver, string $name, Scope $scope): ?array
	{
		$trace = $this->tracer->traceAt($scope);
		if ($trace === null) {
			return null;
		}

		foreach ($trace->getReadFiles() as $file) {
			if (
				$file !== $scope->getFile()
				&& $this->tracer->isFirstParty($file)
				&& $scope instanceof DependencyTracker
			) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		$read = $trace->readAt($receiver, $name);
		if ($read === null || $read[0] === Certainty::UNKNOWN) {
			return null;
		}

		[$presence, $reasons, $onThis] = $read;

		return $presence !== Certainty::MAYBE || !$onThis ? [$presence, $reasons] : null;
	}

	/**
	 * @param list<string> $classes
	 * @return array{Certainty::*, list<string>}|null
	 */
	private function classLevel(Expr $receiver, string $name, array $classes, Scope $scope): ?array
	{
		$prefix = self::pathFromThis($receiver, $scope);
		$asks = [];
		if ($prefix !== null && $scope->isInClass()) {
			$class = $scope->getClassReflection();
			if ($prefix !== '') {
				$outer = $this->children->childOf($class->getName(), $prefix);
				if ($outer === null || $outer->getPresence() !== Certainty::HAPPENS) {
					return null;
				}
			}

			$asks[] = [$class->getName(), $prefix === '' ? $name : $prefix . '-' . $name, !$class->isFinalByKeyword()];
		} else {
			foreach ($classes as $class) {
				$asks[] = [
					$class,
					$name,
					!$this->reflectionProvider->hasClass($class) || !$this->reflectionProvider->getClass(
						$class,
					)->isFinalByKeyword(),
				];
			}
		}

		$presence = null;
		$reasons = [];
		foreach ($asks as [$class, $path, $open]) {
			$answer = $this->children->childOf($class, $path);
			if ($answer === null) {
				return null;
			}

			foreach ($answer->getReadFiles() as $file) {
				if ($file !== $scope->getFile() && $scope instanceof DependencyTracker) {
					$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
				}
			}

			$answered = $answer->getPresence();
			$openReasons = $answer->getOpenReasons();
			$closed = $answer->getPresenceIfClosed();
			if ($closed !== null && $answered !== Certainty::HAPPENS && !$this->isAnonymous($class)) {
				if ($scope instanceof DependencyTracker) {
					$scope->trackValueDependency(ComponentAddValues::class, ComponentAdds::key($class, $path));
				}

				$openReasons = $this->adds->reasons($class, $path);
				if ($openReasons === []) {
					$answered = $closed;
					$open = $open && !$this->project;
				}
			}

			$presence = $presence === null || $presence === $answered ? $answered : Certainty::MAYBE;
			foreach ($openReasons as $reason) {
				if (!in_array($reason, $reasons, true)) {
					$reasons[] = $reason;
				}
			}

			if ($open && $answered !== Certainty::HAPPENS && !in_array(self::SUBCLASS, $reasons, true)) {
				$reasons[] = self::SUBCLASS;
			}
		}

		return $presence === null ? null : [$presence === Certainty::UNKNOWN ? Certainty::MAYBE : $presence, $reasons];
	}

	// An anonymous class is known only where its declaration is analysed, not where the result cache asks the value.
	private function isAnonymous(string $class): bool
	{
		return !$this->reflectionProvider->hasClass($class) || $this->reflectionProvider->getClass(
			$class,
		)->isAnonymous();
	}

	// The classes of a container the receiver is, null where it may be anything else, a form container, whose existence
	// the Forms shape answers, or a class reading its children its own way (an offsetGet() or getComponent() other than
	// the component model's).

	/**
	 * @return list<string>|null
	 */
	private function containerClasses(Expr $receiver, string $method, Scope $scope): ?array
	{
		$type = $scope->getType($receiver);
		$classes = $type->getObjectClassNames();
		if ($classes === [] || !$type->isObject()->yes()) {
			return null;
		}

		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if (
				!$reflection->is(IContainer::class)
				|| $reflection->is(self::FORMS_CONTAINER)
				|| !$reflection->getNativeReflection()->hasMethod($method)
				|| !AttachmentTransitions::isComponentModelMethod(
					$reflection->getNativeReflection()->getMethod($method),
				)
			) {
				return null;
			}
		}

		return $classes;
	}

	/**
	 * @return array{Expr, Expr, Expr|null}|null
	 */
	private static function read(Node $node): ?array
	{
		if ($node instanceof ArrayDimFetch) {
			return $node->dim === null ? null : [$node->var, $node->dim, null];
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| $node->isPartialFunctionApplication()
			|| !in_array(strtolower($node->name->toString()), ['getcomponent', 'offsetget'], true)
		) {
			return null;
		}

		$args = $node->getArgs();
		if ($args === [] || $args[0]->unpack || $args[0]->name !== null || count($args) > 2) {
			return null;
		}

		return [$node->var, $args[0]->value, $args[1]->value ?? null];
	}

	// The path of literal names a receiver reads from `$this` ('' for `$this` itself), or null.
	private static function pathFromThis(Expr $receiver, Scope $scope): ?string
	{
		$segments = [];
		while (true) {
			if ($receiver instanceof Variable && $receiver->name === 'this') {
				return implode('-', $segments);
			}

			$read = self::read($receiver);
			if ($read === null || $read[2] !== null) {
				return null;
			}

			$names = $scope->getType($read[1])->getConstantStrings();
			if (count($names) !== 1) {
				return null;
			}

			array_unshift($segments, $names[0]->getValue());
			$receiver = $read[0];
		}
	}

}
