<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use OriPhpstan\Nette\Component\Tracing\AttachmentTrace;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_merge;
use function count;
use function implode;
use function sprintf;
use function strtolower;
use function substr;

/**
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements MultipleNodeTypesRule<Expr>
 */
final class ComponentExistenceRule implements MultipleNodeTypesRule
{

	public const FORMS_CONTAINER = 'Nette\Forms\Container';

	private bool $enabled;

	private AttachmentTracer $tracer;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private ChildExistence $existence;

	public function __construct(
		ConfigurationGuard $guard,
		AttachmentTracer $tracer,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		ChildExistence $existence,
		bool $enabled
	)
	{
		$guard->validate();
		$this->tracer = $tracer;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->existence = $existence;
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
		// A template's reads are the component–Latte bridge's, judged per renderer (LatteComponent).
		if (!$this->enabled || substr($scope->getFile(), -6) === '.latte') {
			return [];
		}

		if ($node instanceof Isset_) {
			$errors = [];
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && $var->dim !== null) {
					$errors = array_merge($errors, $this->check($node, $var->var, $var->dim, 'isset()', $scope));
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
			return $this->check($node, $node->var, $node->getArgs()[0]->value, 'offsetExists()', $scope);
		}

		if ($node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true) {
			return [];
		}

		$read = ChildRead::of($node);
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

		if (ExistenceGuard::guarded($receiver, $nameExpr, $scope)) {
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

		$owner = $receiver instanceof Variable && $receiver->name === 'this' && $scope->isInClass()
			? $scope->getClassReflection()->getName()
			: implode('|', $classes);
		$judged = $this->judged($node, $receiver, $name, $classes, $scope);
		if ($judged === null) {
			return [];
		}

		$caught = ExistenceGuard::caught($node, $scope, $this->reflectionProvider);
		if (isset($judged['pending'])) {
			self::pend(
				$caught ? ExistencePendingJudgement::CAUGHT_READ : ExistencePendingJudgement::READ,
				$name,
				$owner,
				$node->getStartLine(),
				$judged['pending'],
				$scope,
				ReadFollowUpNodeVisitor::followUp($node, $scope),
			);

			return [];
		}

		$error = ExistenceVerdict::read(
			$name,
			$owner,
			$judged[0],
			$judged[1],
			$caught,
			null,
			0,
			ReadFollowUpNodeVisitor::followUp($node, $scope),
			$judged[2] ?? [],
		);

		return $error === null ? [] : [$error];
	}

	// An existence check whose answer the tree proves: the child is held after the check's lazy read on every path (a
	// factory makes it so), or no path holds it on a closed container.

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function check(Node $node, Expr $receiver, Expr $nameExpr, string $spelling, Scope $scope): array
	{
		$names = $scope->getType($nameExpr)->getConstantStrings();
		$classes = count($names) === 1 ? $this->containerClasses($receiver, 'offsetExists', $scope) : null;
		if ($classes === null) {
			return [];
		}

		$name = $names[0]->getValue();
		$owner = $receiver instanceof Variable && $receiver->name === 'this' && $scope->isInClass()
			? $scope->getClassReflection()->getName()
			: implode('|', $classes);
		$judged = $this->observed($receiver, $name, $scope);
		if ($judged === null && $this->refused($node, $receiver, $scope)) {
			return [];
		}

		if ($judged === null) {
			$partials = $this->classLevel($receiver, $name, $classes, $scope);
			if ($partials === null) {
				return [];
			}

			if (self::pending($partials)) {
				self::pend($spelling, $name, $owner, $receiver->getStartLine(), $partials, $scope);

				return [];
			}

			$judged = $this->resolved($partials);
			if ($judged[0] === Certainty::HAPPENS && self::inConstructor($receiver, $scope)) {
				// The class answers what the constructor leaves, not what it holds while it runs.
				return [];
			}
		}

		$error = ExistenceVerdict::check($name, $owner, $spelling, $judged[0], $judged[1]);

		return $error === null ? [] : [$error];
	}

	private static function inConstructor(Expr $receiver, Scope $scope): bool
	{
		$function = $scope->getFunction();

		return $receiver instanceof Variable
			&& $receiver->name === 'this'
			&& $function !== null
			&& strtolower($function->getName()) === '__construct';
	}

	// The class answers first: a child it holds after the read on every path is there whatever the body did, and only
	// a read it does not prove asks the trace of the body holding it, which is the costlier answer.

	// The answer, or the tree's partial answers where the adds of every file decide, judged at the end of the run.

	/**
	 * @param list<string> $classes
	 * @return array{0: Certainty::*, 1: list<string>, 2?: list<string>}|array{pending: non-empty-list<Partial>}|null
	 */
	private function judged(Node $node, Expr $receiver, string $name, array $classes, Scope $scope): ?array
	{
		$partials = $this->classLevel($receiver, $name, $classes, $scope);
		$class = $partials === null || self::pending($partials)
			? null
			: [...$this->resolved($partials), ChildExistence::closedTips($partials)];
		if ($class !== null && $class[0] === Certainty::HAPPENS) {
			return $class;
		}

		$observed = $this->observed($receiver, $name, $scope);
		if ($observed === null && $this->refused($node, $receiver, $scope)) {
			return null;
		}

		$observed ??= $class;
		if (
			$observed !== null
			&& $observed[0] === Certainty::NEVER
			&& $partials !== null
			&& self::instance($partials)
		) {
			// A child the body's read created may have got the name earlier, where its path was read before the body.
			$observed = null;
		}

		if ($observed !== null || $partials === null) {
			return $observed;
		}

		return ['pending' => $partials];
	}

	/**
	 * @param list<Partial> $partials
	 */
	private static function instance(array $partials): bool
	{
		foreach ($partials as $partial) {
			if (isset($partial[6])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<Partial> $partials
	 */
	private static function pending(array $partials): bool
	{
		foreach ($partials as $partial) {
			if (ChildExistence::isPending($partial)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param non-empty-list<Partial> $partials
	 * @return array{Certainty::*, list<string>}
	 */
	private function resolved(array $partials): array
	{
		$answers = [];
		foreach ($partials as $partial) {
			$answers[] = $this->existence->resolved($partial, null);
		}

		return ChildExistence::joined($answers);
	}

	/**
	 * @param list<Partial> $partials
	 */
	private static function pend(
		string $kind,
		string $name,
		string $owner,
		int $line,
		array $partials,
		Scope $scope,
		?string $followUp = null
	): void
	{
		if ($scope instanceof CollectedDataEmitter) {
			$scope->emitCollectedData(
				PendingExistenceCollector::class,
				[$kind, $name, $owner, $line, $partials, $followUp],
			);
		}
	}

	// The trace of the body holding a read of a value it holds proves no path reaches the read: no path did, and it lies
	// in an arm every path the trace handed was refused on (AttachmentTrace::isRefused()).
	private function refused(Node $node, Expr $receiver, Scope $scope): bool
	{
		$trace = AttachmentTrace::holdsValueOf($receiver) ? $this->tracer->traceAt($scope) : null;

		return $trace !== null && $trace->isRefused($node);
	}

	// What the trace of the body holding the read found the receiver holding there, unless the receiver is $this and
	// the body did not add the child itself: the class answers that. With the tips of the closed project's answers the
	// trace rests on.

	/**
	 * @return array{Certainty::*, list<string>, list<string>}|null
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

		return $presence !== Certainty::MAYBE || !$onThis ? [$presence, $reasons, $trace->getClosedTips()] : null;
	}

	/**
	 * @param list<string> $classes
	 * @return non-empty-list<Partial>|null
	 */
	private function classLevel(Expr $receiver, string $name, array $classes, Scope $scope): ?array
	{
		$prefix = ChildRead::pathFromThis($receiver, $scope);
		$asks = [];
		if ($prefix !== null && $scope->isInClass()) {
			$class = $scope->getClassReflection();
			if ($prefix !== '') {
				$outer = $this->children->childOf($class->getName(), $prefix);
				if ($outer === null || $outer->getPresence() !== Certainty::HAPPENS) {
					return null;
				}
			}

			$asks[] = [
				$class->getName(),
				$prefix === '' ? $name : $prefix . '-' . $name,
				$this->existence->openness($class->getName(), $prefix === '' ? $name : $prefix, $scope),
			];
		} else {
			foreach ($classes as $class) {
				$asks[] = [$class, $name, $this->existence->openness($class, $name, $scope)];
			}
		}

		$partials = [];
		foreach ($asks as [$class, $path, [$subclassReasons, $closedTip]]) {
			$partial = $this->existence->partial($class, $path, $subclassReasons, $scope, $closedTip);
			if ($partial === null) {
				return null;
			}

			$partials[] = $partial;
		}

		return $partials === [] ? null : $partials;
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

}
