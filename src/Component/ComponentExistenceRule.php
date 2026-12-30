<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\Application\UI\Multiplier;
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
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\MultiplierRows;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_map;
use function array_merge;
use function count;
use function implode;
use function in_array;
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

	private OverriddenReads $overridden;

	private ?MultiplierRows $multipliers;

	public function __construct(
		ConfigurationGuard $guard,
		AttachmentTracer $tracer,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		ChildExistence $existence,
		bool $enabled,
		?OverriddenReads $overridden = null,
		?MultiplierRows $multipliers = null
	)
	{
		$guard->validate();
		$this->tracer = $tracer;
		$this->children = $children;
		$this->overridden = $overridden ?? new OverriddenReads($children, $tracer);
		$this->reflectionProvider = $reflectionProvider;
		$this->existence = $existence;
		$this->enabled = $enabled;
		$this->multipliers = $multipliers;
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [ArrayDimFetch::class, MethodCall::class, Isset_::class, Empty_::class];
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
					$errors = array_merge($errors, $this->check($node, $var->var, $var->dim, 'in isset()', $scope));
				}
			}

			return $errors;
		}

		if ($node instanceof Empty_) {
			$checked = $node->expr;

			return $checked instanceof ArrayDimFetch
				&& $checked->dim !== null
				&& ($this->containers($checked->var, 'offsetGet', $scope)[1] ?? null) === null
				? $this->check($node, $checked->var, $checked->dim, 'in empty()', $scope)
				: [];
		}

		if (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& strtolower($node->name->toString()) === 'offsetexists'
			&& !$node->isPartialFunctionApplication()
			&& isset($node->getArgs()[0])
			&& !$node->getArgs()[0]->unpack
		) {
			return $this->check($node, $node->var, $node->getArgs()[0]->value, 'in offsetExists()', $scope);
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

		$names = ComponentPath::offsetNames($scope->getType($nameExpr));
		if (count($names) !== 1) {
			return [];
		}

		$name = $names[0];
		$containers = $this->containers(
			$receiver,
			$node instanceof MethodCall && $node->name instanceof Identifier ? $node->name->toString() : 'offsetGet',
			$scope,
		);
		if ($containers === null) {
			return [];
		}

		[$classes, $own] = $containers;
		$given = $this->overridden->given($receiver, $node, $scope);
		$subclassReason = null;
		if ($given !== null && $given[1] === OverriddenReads::SUBCLASS) {
			$subclassReason = OffsetGetOverride::subclassReason($given[0]);
			$given = null;
		}

		$override = $own === null
			? ($given === null || $given[1] !== null ? null : [$given[0], true])
			: [$own, false];
		$owner = $receiver instanceof Variable && $receiver->name === 'this' && $scope->isInClass()
			? $scope->getClassReflection()->getName()
			: implode('|', $classes);
		$segments = ComponentPath::split($name);
		foreach ($segments as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				if ($override !== null) {
					return [ExistenceVerdict::overridden($name, $owner, $override)];
				}

				if ($subclassReason !== null) {
					$error = ExistenceVerdict::read(
						$name,
						$owner,
						Certainty::NEVER,
						[$subclassReason],
						ExistenceGuard::handled($node, $scope, $this->reflectionProvider, $this->overridden),
					);

					return $error === null ? [] : [$error];
				}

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

		$judged = $given !== null && $given[1] === OverriddenReads::REPLACED
			? null
			: $this->judged($node, $receiver, $name, $classes, $scope);
		if ($given !== null && $given[1] !== null && ($judged[0] ?? null) !== Certainty::HAPPENS) {
			$judged = $this->judgedAsDeclared($name, $classes, $scope);
		}

		if ($judged === null) {
			return [];
		}

		if ($subclassReason !== null && $own === null) {
			$judged = self::openedBy($judged, $subclassReason);
		}

		$caught = ExistenceGuard::handled($node, $scope, $this->reflectionProvider, $this->overridden);
		if (isset($judged['pending'])) {
			self::pend(
				$caught ? ExistencePendingJudgement::CAUGHT_READ : ExistencePendingJudgement::READ,
				$name,
				$owner,
				$node->getStartLine(),
				$judged['pending'],
				$scope,
				ReadFollowUpNodeVisitor::followUp($node, $scope),
				$override,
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
			$override,
		);

		return $error === null ? [] : [$error];
	}

	/**
	 * @param array{0: Certainty::*, 1: list<string>, 2?: list<string>}|array{pending: non-empty-list<Partial>} $judged
	 * @return array{0: Certainty::*, 1: list<string>, 2?: list<string>}|array{pending: non-empty-list<Partial>}
	 */
	private static function openedBy(array $judged, string $reason): array
	{
		if (isset($judged['pending'])) {
			$partials = [];
			foreach ($judged['pending'] as $partial) {
				$partials[] = ChildExistence::openedBy($partial, $reason);
			}

			return ['pending' => $partials];
		}

		if (!in_array($reason, $judged[1], true)) {
			$judged[1][] = $reason;
		}

		return $judged;
	}

	/**
	 * An existence check whose answer the tree proves: the child is held after the check's lazy read on every path, or
	 * no path holds it on a closed container.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function check(Node $node, Expr $receiver, Expr $nameExpr, string $spelling, Scope $scope): array
	{
		$names = ComponentPath::offsetNames($scope->getType($nameExpr));
		$containers = count($names) === 1 ? $this->containers($receiver, 'offsetExists', $scope) : null;
		if (
			$containers === null
			|| $containers[1] !== null
			|| $this->overridden->given($receiver, $node, $scope) !== null
		) {
			return [];
		}

		$classes = $containers[0];
		if (in_array(Multiplier::class, $classes, true)) {
			// MultiplierRowCheckRule answers it.
			return [];
		}

		$name = $names[0];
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

		if (
			$judged[0] === Certainty::HAPPENS
			&& $this->multipliers !== null
			&& $this->multipliers->mayLack($receiver, $scope)
		) {
			return [];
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

	/**
	 * The answer for a receiver known by its declared type alone.
	 *
	 * @param list<string> $classes
	 * @return array{0: Certainty::*, 1: list<string>, 2?: list<string>}|array{pending: non-empty-list<Partial>}|null
	 */
	private function judgedAsDeclared(string $name, array $classes, Scope $scope): ?array
	{
		$partials = $this->partials(
			array_map(
				fn (string $class): array => [$class, $name, $this->existence->openness($class, $name, $scope)],
				$classes,
			),
			$scope,
		);
		if ($partials === null || self::pending($partials)) {
			return $partials === null ? null : ['pending' => $partials];
		}

		return [...ChildExistence::ofRead($this->resolved($partials)), ChildExistence::closedTips($partials)];
	}

	/**
	 * The answer, or the tree's partial answers where the adds of every file decide, judged at the end of the run.
	 *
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
		if ($observed !== null) {
			$observed = [...ChildExistence::ofRead([$observed[0], $observed[1]]), $observed[2]];
		}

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
	 * @param array{string, bool}|null $override
	 */
	private static function pend(
		string $kind,
		string $name,
		string $owner,
		int $line,
		array $partials,
		Scope $scope,
		?string $followUp = null,
		?array $override = null
	): void
	{
		if ($scope instanceof CollectedDataEmitter) {
			$entry = [$kind, $name, $owner, $line, $partials, $followUp];
			if ($override !== null) {
				$entry[] = $override;
			}

			$scope->emitCollectedData(PendingExistenceCollector::class, SentText::encode($entry));
		}
	}

	/**
	 * Whether the trace of the body holding a read of a value it holds proves no path reaches the read: it lies in an
	 * arm every path the trace handed was refused on.
	 */
	private function refused(Node $node, Expr $receiver, Scope $scope): bool
	{
		$trace = AttachmentTrace::holdsValueOf($receiver) ? $this->tracer->traceAt($scope) : null;

		return $trace !== null && $trace->isRefused($node);
	}

	/**
	 * What the trace of the body holding the read found the receiver holding there, with the tips of the closed-project
	 * answers the trace rests on.
	 *
	 * @return array{Certainty::*, list<string>, list<string>}|null null where the receiver is $this and the body did
	 *   not add the child itself: the class answers that
	 */
	private function observed(Expr $receiver, string $name, Scope $scope): ?array
	{
		$trace = $this->tracer->trackedTraceAt($scope);
		if ($trace === null) {
			return null;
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
		$prefix = $this->overridden->pathFromThis($receiver, $scope);
		$asks = [];
		if ($prefix !== null && $scope->isInClass()) {
			$class = $scope->getClassReflection();
			if ($prefix !== '') {
				$outer = $this->children->childOf($class->getName(), $prefix);
				if (
					$outer === null
					|| ChildExistence::ofRead(
						[$outer->getPresence(), $outer->getOpenReasons()],
					)[0] !== Certainty::HAPPENS
				) {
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

		return $this->partials($asks, $scope);
	}

	/**
	 * @param list<array{string, string, array{list<string>, string|null}}> $asks each a class, a path and its openness
	 * @return non-empty-list<Partial>|null
	 */
	private function partials(array $asks, Scope $scope): ?array
	{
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

	/**
	 * The classes of a container the receiver is, and the method by which one of them reads its children its own way.
	 *
	 * @return array{list<string>, string|null}|null null where it may be anything else, a form container or a class
	 *   the component model reads no child of
	 */
	private function containers(Expr $receiver, string $method, Scope $scope): ?array
	{
		$type = $scope->getType($receiver);
		$classes = $type->getObjectClassNames();
		if ($classes === [] || !$type->isObject()->yes()) {
			return null;
		}

		$override = null;
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if (
				!$reflection->is(IContainer::class)
				|| $reflection->is(self::FORMS_CONTAINER)
				|| !$reflection->getNativeReflection()->hasMethod($method)
			) {
				return null;
			}

			$read = $reflection->getNativeReflection()->getMethod($method);
			if (AttachmentTransitions::isComponentModelMethod($read)) {
				continue;
			}

			if (AttachmentTransitions::overriddenRead($reflection, $method) === null) {
				return null;
			}

			$override ??= $reflection->getNativeMethod($method)->getDeclaringClass()->getName() . '::'
				. $read->getName() . '()';
		}

		return [$classes, $override];
	}

}
