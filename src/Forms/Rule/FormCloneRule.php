<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\ComponentModel\Container as ComponentContainer;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Analyzer\CalleeShapeResolver;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;
use function implode;
use function is_string;
use function sprintf;
use function strncmp;
use function strtolower;

// nette/forms' Container::__clone() throws on every supported line (FormCloneVendorTest): a clone of a form, a container
// or a replicator always throws, unless a __clone() on the way does not call its parent's; a component-model container
// clones its attached children, so a control that may hold a form may throw, and throws where the component trace proves
// a form attached to it, or under its children, at the clone.

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class FormCloneRule implements MultipleNodeTypesRule
{

	private const IDENTIFIER = 'orisai.nette.forms.cloneNotSupported';

	private const POSSIBLY_IDENTIFIER = 'orisai.nette.forms.possiblyCloneNotSupported';

	private const CERTAIN = 'certain';

	private const POSSIBLE = 'possible';

	private bool $enabled;

	private ContainerModel $model;

	private CalleeShapeResolver $methods;

	private ReflectionProvider $reflectionProvider;

	private ClonedChildren $clonedChildren;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ContainerModel $model,
		Parser $parser,
		FormShapeCache $cache,
		ReflectionProvider $reflectionProvider,
		ClonedChildren $clonedChildren
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->model = $model;
		$this->methods = new CalleeShapeResolver($parser, $reflectionProvider, $cache);
		$this->reflectionProvider = $reflectionProvider;
		$this->clonedChildren = $clonedChildren;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function getNodeTypes(): array
	{
		return [Clone_::class, FuncCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$cloned = $this->enabled ? self::cloned($node) : null;
		if ($cloned === null) {
			return [];
		}

		return $this->model->trackDependencies(
			$scope,
			fn (): array => $this->errors($node, $cloned, $scope),
		);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function errors(Expr $node, Expr $cloned, Scope $scope): array
	{
		$type = $scope->getType($cloned);
		[$verdict, $controls] = $this->verdict($type);
		$classes = $type->getObjectClassNames();
		$attached = $verdict !== self::CERTAIN ? $this->attachedForms($node, $classes, $scope) : null;
		if (($verdict === null && $attached === null) || $this->caught($node, $scope)) {
			return [];
		}

		$described = $classes === [] ? IComponent::class : implode('|', $classes);
		if ($attached !== null) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::IDENTIFIER)
					->tip(sprintf(
						'A component-model container clones its attached children, and %s is attached to it here on every path.',
						implode(' or ', $attached),
					))
					->build(),
			];
		}

		if ($verdict === self::CERTAIN) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::IDENTIFIER)
					->build(),
			];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
				$described,
				NotImplementedException::class,
			))
				->identifier(self::POSSIBLY_IDENTIFIER)
				->tip($controls
					? 'A component-model container clones its attached children, and a form may be one of them.'
					: 'The object may be a form or a container of one.')
				->build(),
		];
	}

	private static function cloned(Node $node): ?Expr
	{
		if ($node instanceof Clone_) {
			return $node->expr;
		}

		if (
			!$node instanceof FuncCall
			|| !$node->name instanceof Name
			|| $node->name->toLowerString() !== 'clone'
			|| $node->isFirstClassCallable()
			|| $node->isPartialFunctionApplication()
		) {
			return null;
		}

		$first = $node->getArgs()[0] ?? null;

		return $first === null || $first->unpack ? null : $first->value;
	}

	/**
	 * @return array{self::CERTAIN|self::POSSIBLE|null, bool} the verdict, and whether a possible one comes from a
	 * component-model container's children
	 */
	private function verdict(Type $type): array
	{
		$forms = new ObjectType(Container::class);
		$classes = $type->getObjectClassNames();
		if ($classes === []) {
			return [
				(new ObjectType(IComponent::class))->isSuperTypeOf($type)->yes() && $forms->isSuperTypeOf(
					$type,
				)->maybe()
					? self::POSSIBLE
					: null,
				false,
			];
		}

		$certain = 0;
		$possible = false;
		$controls = false;
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(Container::class)) {
				$reaches = $this->reaches($reflection, Container::class);
				if ($reaches === true) {
					$certain++;
				} elseif ($reaches === null) {
					$possible = true;
				}

				continue;
			}

			if ($reflection->is(ComponentContainer::class)) {
				if (
					$this->mayHoldForm($reflection)
					&& $this->reaches(
						$reflection,
						ComponentContainer::class,
					) !== false
				) {
					$possible = true;
					$controls = true;
				}

				continue;
			}

			if (
				$reflection->isInterface()
				&& $reflection->is(IComponent::class)
				&& $forms->isSuperTypeOf(new ObjectType($class))->maybe()
			) {
				$possible = true;
			}
		}

		if ($certain === count($classes)) {
			return [self::CERTAIN, false];
		}

		return [$certain > 0 || $possible ? self::POSSIBLE : null, $controls];
	}

	// The classes of the forms containers the component trace proves attached at the clone to every object it copies, on
	// every path reaching it (added or created through a factory before it, as a child or under children), where the
	// clone is the whole expression, the assigned value or the returned value of its statement and every class the value
	// and the children between may be reaches the component model's __clone(); null otherwise. Asked for a control whose
	// factories attach no form too.

	/**
	 * @param list<string> $classes
	 * @return non-empty-list<string>|null
	 */
	private function attachedForms(Expr $node, array $classes, Scope $scope): ?array
	{
		if ($classes === []) {
			return null;
		}

		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			$target = $reflection->is(Container::class) ? Container::class : ComponentContainer::class;
			if (!$reflection->is(ComponentContainer::class) || $this->reaches($reflection, $target) !== true) {
				return null;
			}
		}

		if (!$this->isWholeOperation($node, $scope)) {
			return null;
		}

		$copied = $this->clonedChildren->formsAt($node, $scope);
		if ($copied === null) {
			return null;
		}

		[$forms, $between] = $copied;
		foreach ([Container::class => $forms, ComponentContainer::class => $between] as $target => $copiedClasses) {
			foreach ($copiedClasses as $copiedClass) {
				if (
					!$this->reflectionProvider->hasClass($copiedClass)
					|| $this->reaches($this->reflectionProvider->getClass($copiedClass), $target) !== true
				) {
					return null;
				}
			}
		}

		return $forms;
	}

	// Nothing of the statement runs before the clone: the trace answers for the state before the statement.
	private function isWholeOperation(Expr $node, Scope $scope): bool
	{
		$structure = ReadPoint::structureAround($this->model->fileStatements($scope), $node);
		if ($structure === null) {
			return false;
		}

		$chain = $structure->chainOf($node);
		$statement = $chain === [] ? null : $chain[count($chain) - 1]->getStatement();
		if ($statement instanceof Return_) {
			return $statement->expr === $node;
		}

		if (!$statement instanceof Expression) {
			return false;
		}

		$expr = $statement->expr;
		if (
			$expr instanceof Assign
			&& (
				($expr->var instanceof Variable && is_string($expr->var->name))
				|| (
					$expr->var instanceof PropertyFetch
					&& $expr->var->var instanceof Variable
					&& $expr->var->var->name === 'this'
					&& $expr->var->name instanceof Identifier
				)
			)
		) {
			$expr = $expr->expr;
		}

		return $expr === $node;
	}

	// Whether the class's __clone() reaches the one the target class declares: true where every override on the way
	// calls its parent's, false where one does not, null where a body cannot be read.
	private function reaches(ClassReflection $class, string $target): ?bool
	{
		for ($depth = 0; $depth < 16; $depth++) {
			if (!$class->hasNativeMethod('__clone')) {
				return false;
			}

			$declaring = $class->getNativeMethod('__clone')->getDeclaringClass();
			if ($declaring->getName() === $target) {
				return true;
			}

			$method = $this->methods->methodNodeOf($declaring->getName(), '__clone');
			if ($method === null) {
				return null;
			}

			if (!self::callsParentClone($method)) {
				return false;
			}

			$parent = $declaring->getParentClass();
			if ($parent === null) {
				return false;
			}

			$class = $parent;
		}

		return null;
	}

	private static function callsParentClone(ClassMethod $method): bool
	{
		return (new NodeFinder())->findFirst(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof StaticCall
				&& $node->class instanceof Name
				&& $node->class->toLowerString() === 'parent'
				&& $node->name instanceof Identifier
				&& $node->name->toLowerString() === '__clone',
		) !== null;
	}

	// A control holds a form only once something attached it: a factory of one, or a method of the class adding one.
	private function mayHoldForm(ClassReflection $class): bool
	{
		$forms = new ObjectType(Container::class);
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$name = strtolower($method->getName());
			if ($name === 'createcomponent' || strncmp($name, 'createcomponent', 15) !== 0) {
				continue;
			}

			$variants = $class->getNativeMethod($method->getName())->getVariants();
			foreach ($variants as $variant) {
				if (!$forms->isSuperTypeOf($variant->getReturnType())->no()) {
					return true;
				}
			}
		}

		return false;
	}

	// Inside a try whose catch takes the exception, in a method, a function, a closure or a file's top level (directly,
	// not from a closure the try creates).
	private function caught(Expr $node, Scope $scope): bool
	{
		$structure = ReadPoint::structureAround($this->model->fileStatements($scope), $node);
		if ($structure === null) {
			return false;
		}

		$exception = new ObjectType(NotImplementedException::class);
		foreach ($structure->chainOf($node) as $position) {
			$try = $position->getOwner();
			if (!$try instanceof TryCatch) {
				continue;
			}

			foreach ($try->catches as $catch) {
				foreach ($catch->types as $caughtType) {
					if ((new ObjectType($caughtType->toString()))->isSuperTypeOf($exception)->yes()) {
						return true;
					}
				}
			}
		}

		return false;
	}

}
