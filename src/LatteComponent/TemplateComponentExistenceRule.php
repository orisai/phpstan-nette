<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Shape\PassedReads;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\MissingFormCollector;
use OriPhpstan\Nette\Latte\Includes\ReachingRenderers;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteProvenanceTipRule;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function implode;

/**
 * @phpstan-import-type Partial from ChildExistence
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class TemplateComponentExistenceRule implements MultipleNodeTypesRule
{

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private TemplateRenderers $renderers;

	private ChildExistence $existence;

	private TemplateEdgeIndex $edges;

	private ReflectionProvider $reflectionProvider;

	private OverriddenReads $overridden;

	private bool $enabled;

	/** @var array<string, true> */
	private array $reported = [];

	public function __construct(
		ConfigurationGuard $guard,
		TemplateRenderers $renderers,
		ChildExistence $existence,
		TemplateEdgeIndex $edges,
		ReflectionProvider $reflectionProvider,
		OverriddenReads $overridden
	)
	{
		$this->overridden = $overridden;
		$this->edges = $edges;
		$this->reflectionProvider = $reflectionProvider;
		$guard->validate();
		$this->renderers = $renderers;
		$this->existence = $existence;
		$this->enabled = $guard->isComponentEnabled() && $guard->isLatteEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [FileNode::class, ArrayDimFetch::class, MethodCall::class, StaticCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// One analysis of a file starts with its FileNode, the one node type here that is no expression; a process may
		// analyse the same file again.
		if (!$node instanceof Expr) {
			$this->reported = [];

			return [];
		}

		if (
			!$this->enabled
			|| !TemplatePath::is($scope->getFile())
			|| $node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true
		) {
			return [];
		}

		$read = RendererRead::of($node, $scope);
		if ($read === null) {
			return [];
		}

		if ($read->getThrow() !== null && !$scope->getType($read->getThrow())->isTrue()->yes()) {
			return [];
		}

		if (
			$node instanceof ArrayDimFetch
			&& ($scope->isInExpressionAssign($node) || $scope->isUndefinedExpressionAllowed($node))
		) {
			return [];
		}

		$names = ComponentPath::offsetNames($scope->getType($read->getNameExpr()));
		if (count($names) !== 1) {
			return [];
		}

		// The guard is matched by the printed read, so a compiled `"x"` is spelled as the template's `'x'`.
		$name = $names[0];
		$nameExpr = new String_($name);
		$receiver = $node instanceof StaticCall ? new Variable($read->getVariable()) : self::receiverOf($node);
		if (
			$receiver === null
			|| ExistenceGuard::guarded($receiver, $read->getNameExpr(), $scope)
			|| ExistenceGuard::guarded($receiver, $nameExpr, $scope)
			|| ($node instanceof StaticCall && $this->guardedOnPresenter($nameExpr, $scope))
		) {
			return [];
		}

		foreach (ComponentPath::split($name) as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return [];
			}
		}

		$classes = $this->typedClasses($read, $scope);
		$owner = $scope->getType($receiver)->describe(VerbosityLevel::typeOnly());
		if ($classes === [] && $node instanceof StaticCall) {
			$classes = $this->renderers->controlClassesOf($scope);
			$owner = ReachingRenderers::commonClass($classes);
		}

		if ($classes === []) {
			return [];
		}

		// Inside a form the Forms shape decides, as it does in PHP.
		$prefix = implode('-', $read->getPrefix());
		if (
			$prefix !== ''
			&& !(new ObjectType(self::FORMS_CONTAINER))->isSuperTypeOf(
				$scope->getType($receiver),
			)->no()
		) {
			return [];
		}

		$isForm = RendererRead::isForm($node);
		$answers = [];
		$partials = [];
		$pending = false;
		$override = null;
		foreach ($classes as $class) {
			if ($prefix !== '') {
				$outer = $this->existence->partial($class, $prefix, [], $scope);
				if (
					$outer === null
					|| ChildExistence::isPending($outer)
					|| ChildExistence::ofRead($this->existence->resolved($outer, null))[0] !== Certainty::HAPPENS
				) {
					return [];
				}
			}

			[$subclassReasons, $closedTip] = $this->existence->openness(
				$class,
				$prefix === '' ? $name : $prefix,
				$scope,
			);
			$partial = $this->existence->partial(
				$class,
				$prefix === '' ? $name : $prefix . '-' . $name,
				$subclassReasons,
				$scope,
				$closedTip,
			);
			if ($partial === null) {
				return [];
			}

			// `{form x}` reads the control by offsetGet(), `{control x}` by getComponent() of the component model.
			$offsetRead = $isForm ? new ArrayDimFetch($receiver, $nameExpr, $node->getAttributes()) : $node;
			if ($offsetRead instanceof ArrayDimFetch || $offsetRead instanceof MethodCall) {
				[$partial, $classOverride] = $this->overridden($offsetRead, $read, $name, $class, $partial, $scope);
				$override ??= $classOverride;
			}

			$pending = $pending || ChildExistence::isPending($partial);
			$partials[$class] = $partial;
			$answers[$class] = ChildExistence::ofRead($this->existence->resolved($partial, null));
		}

		[$presence, $reasons] = ChildExistence::joined(array_values($answers));
		if (!$pending && $presence === Certainty::HAPPENS) {
			return [];
		}

		// Each context is a clone of the body and answers the same, as renderers are the template's: one read reports once.
		$line = $node->getStartLine() > 0 ? $node->getStartLine() : $read->getNameExpr()->getStartLine();
		$key = $line . "\0" . $read->getVariable() . "\0" . $name;
		if (isset($this->reported[$key])) {
			return [];
		}

		$this->reported[$key] = true;
		$caught = ExistenceGuard::caught($node, $scope, $this->reflectionProvider);
		$byOffset = $isForm || ChildRead::isByOffset($node);
		$handled = $caught
			|| PassedReads::isPassed($receiver, $nameExpr, $byOffset, $scope, $this->overridden)
			|| ($node instanceof StaticCall && $this->passedOnPresenter($nameExpr, $byOffset, $scope));
		if ($isForm && !$caught) {
			$scope->emitCollectedData(MissingFormCollector::class, SentText::encode([
				$this->renderers->templateOf($scope),
				$line,
				$name,
				array_keys(array_filter(
					$answers,
					static fn (array $answer): bool => $answer[0] !== Certainty::HAPPENS,
				)),
			]));
		}

		if ($pending) {
			$scope->emitCollectedData(PendingTemplateExistenceCollector::class, SentText::encode([
				$name,
				$owner,
				$read->getVariable(),
				$line,
				$partials,
				LatteProvenanceTipRule::tipOf($node, $scope, $this->edges),
				$handled,
				$override,
				$this->renderers->isPossible($scope),
				$isForm,
			]));

			return [];
		}

		$error = TemplateExistenceVerdict::error(
			$name,
			$owner,
			$presence,
			$reasons,
			$answers,
			$read->getVariable(),
			$line,
			$handled,
			null,
			null,
			ChildExistence::closedTips(array_values($partials)),
			$override,
			$this->renderers->isPossible($scope),
			$isForm,
		);

		return $error === null ? [] : [$error];
	}

	/**
	 * The classes of the read variable, none where its type in the scope does not take every one.
	 *
	 * @return list<string>
	 */
	private function typedClasses(RendererRead $read, Scope $scope): array
	{
		$rendererType = $scope->getType(new Variable($read->getVariable()));
		if (!$rendererType->isNull()->no()) {
			return [];
		}

		$classes = $this->renderers->classesOf($scope, $read->getVariable());
		foreach ($classes as $class) {
			if (!$rendererType->isSuperTypeOf(new ObjectType($class))->yes()) {
				return [];
			}
		}

		return $classes;
	}

	/**
	 * The answer for a read an override of the renderer or of a component below it gives a child or its container by.
	 *
	 * @param ArrayDimFetch|MethodCall $node
	 * @param Partial $partial
	 * @return array{Partial, array{string, bool}|null} the answer, of the class the override declares where it says more
	 *   than the tree, and the override the read is not checked for where the child is not held
	 */
	private function overridden(
		Expr $node,
		RendererRead $read,
		string $name,
		string $class,
		array $partial,
		Scope $scope
	): array
	{
		$held = !ChildExistence::isPending($partial)
			&& $this->existence->resolved($partial, null)[0] === Certainty::HAPPENS;
		if ($held && $read->getPrefix() === []) {
			return [$partial, null];
		}

		$asRenderer = $scope->filterByTruthyValue(
			new Instanceof_(new Variable($read->getVariable()), new FullyQualified($class)),
		);
		$own = $this->overridden->by($node, $asRenderer);
		$given = $this->overridden->given($node->var, $node, $asRenderer);
		if ($own !== null && $this->overridden->isOfSubclass($node, $scope)) {
			$partial = ChildExistence::openedBy($partial, OffsetGetOverride::subclassReason($own));
			$own = null;
		}

		$ofSubclass = $given === null || $given[1] !== null
			? null
			: $this->overridden->subclassReasonOf($node, $scope);
		if ($given !== null && $given[1] === OverriddenReads::SUBCLASS) {
			$ofSubclass = OffsetGetOverride::subclassReason($given[0]);
		}

		if ($ofSubclass !== null) {
			$partial = $own === null ? ChildExistence::openedBy($partial, $ofSubclass) : $partial;
			$given = null;
		}

		$declared = $given === null || $given[1] === null || ($held && $given[1] === OverriddenReads::DECLARED)
			? []
			: $asRenderer->getType($node->var)->getObjectClassNames();
		if (count($declared) === 1) {
			[$reasons, $closedTip] = $this->existence->openness($declared[0], $name, $scope);
			$partial = $this->existence->partial($declared[0], $name, $reasons, $scope, $closedTip) ?? $partial;
			$given = null;
		}

		if ($held && $declared === []) {
			return [$partial, null];
		}

		return [$partial, $own !== null ? [$own, false] : ($given === null ? null : [$given[0], true])];
	}

	/** Whether `{ifset $presenter['x']}` guards the read: in a presenter's template `$control` is the presenter. */
	private function guardedOnPresenter(Expr $nameExpr, Scope $scope): bool
	{
		return $this->isPresenter($scope)
			&& ExistenceGuard::guarded(new Variable(RendererRead::PRESENTER), $nameExpr, $scope);
	}

	private function passedOnPresenter(Expr $nameExpr, bool $byOffset, Scope $scope): bool
	{
		return $this->isPresenter($scope)
			&& PassedReads::isPassed(
				new Variable(RendererRead::PRESENTER),
				$nameExpr,
				$byOffset,
				$scope,
				$this->overridden,
			);
	}

	/** Whether `$control` of the template is its `$presenter`. */
	private function isPresenter(Scope $scope): bool
	{
		$presenters = $this->renderers->classesOf($scope, RendererRead::PRESENTER);

		return $presenters !== []
			&& $presenters === $this->renderers->classesOf($scope, RendererRead::CONTROL);
	}

	private static function receiverOf(Expr $read): ?Expr
	{
		return $read instanceof ArrayDimFetch || $read instanceof MethodCall ? $read->var : null;
	}

}
