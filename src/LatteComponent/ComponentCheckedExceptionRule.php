<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Shape\CaughtReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Shape\PassedReads;
use OriPhpstan\Nette\Component\Tree\FactoryThrows;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Latte\Throws\TemplateThrows;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_filter;
use function is_array;
use function is_string;
use function sprintf;

/**
 * Reports the checked exceptions of the components a template reads and renders, declared by their factories and by the
 * method `{control}` calls.
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class ComponentCheckedExceptionRule implements MultipleNodeTypesRule
{

	private TemplateThrows $throws;

	private TemplateRenderers $renderers;

	private ReflectionProvider $reflectionProvider;

	private OverriddenReads $overridden;

	private bool $discovered;

	/** @var array<string, true> */
	private array $reported = [];

	public function __construct(
		ConfigurationGuard $guard,
		TemplateThrows $throws,
		TemplateRenderers $renderers,
		ReflectionProvider $reflectionProvider,
		OverriddenReads $overridden
	)
	{
		$guard->validate();
		$this->throws = $throws;
		$this->renderers = $renderers;
		$this->reflectionProvider = $reflectionProvider;
		$this->overridden = $overridden;
		$this->discovered = $guard->isLatteDiscoveryEnabled();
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
		if (!$this->throws->areReported()) {
			return [];
		}

		// One analysis of a file starts with its FileNode, the one node type here that is no expression.
		if (!$node instanceof Expr) {
			$this->reported = [];

			return [];
		}

		$method = $scope->getFunctionName();
		if (
			$method === null
			|| !TemplatePath::is($scope->getFile())
			|| is_array($node->getAttribute(CaughtReadNodeVisitor::ATTRIBUTE))
			|| $scope->isInExpressionAssign($node)
		) {
			return [];
		}

		$name = $node instanceof StaticCall ? RendererRead::nameOfTag($node) : ChildRead::of($node)[1] ?? null;
		if ($name === null) {
			return [];
		}

		$errors = [];
		$line = $node->getStartLine() > 0 ? $node->getStartLine() : $name->getStartLine();
		foreach ($this->thrownBy($node, $name, $scope) as $origin => $thrown) {
			$findings = $this->throws->findings($thrown, $line, $method, $scope, sprintf('%s declares it.', $origin));
			foreach ($findings as $exception => $finding) {
				$key = $line . "\0" . $origin . "\0" . $exception;
				if (!isset($this->reported[$key])) {
					$this->reported[$key] = true;
					$errors[] = $finding;
				}
			}
		}

		return $errors;
	}

	/**
	 * @return array<string, Type> what declares them => the exceptions
	 */
	private function thrownBy(Expr $read, Expr $name, Scope $scope): array
	{
		$nameType = $scope->getType($name);
		$render = $read->getAttribute(Helpers::RENDER_METHOD_ATTRIBUTE);
		if ($nameType->isObject()->yes()) {
			return is_string($render)
				? self::thrownByRender($nameType->getObjectClassReflections(), $render, $scope)
				: [];
		}

		$receiver = $read instanceof ArrayDimFetch || $read instanceof MethodCall
			? $read->var
			: new Variable(RendererRead::CONTROL);
		$containers = $this->containersOf($read, $receiver, $scope);
		$throws = [];
		foreach (ComponentPath::offsetNames($nameType) as $child) {
			[$declared, $created] = FactoryThrows::of($containers, $child, $scope);
			if (!$this->exists($read, $receiver, $child, $scope)) {
				$throws += $declared;
			}

			if (is_string($render)) {
				$known = TypeCombinator::removeNull($scope->getType(new MethodCall(
					$receiver,
					new Identifier('getComponent'),
					[new Arg(new String_($child))],
				)))->getObjectClassReflections();
				$rendered = array_filter(
					$known,
					static fn (ClassReflection $class): bool => $class->hasMethod($render),
				);
				$throws += self::thrownByRender($rendered === [] ? $created : $rendered, $render, $scope);
			}
		}

		return $throws;
	}

	/**
	 * @param array<ClassReflection> $components
	 * @return array<string, Type>
	 */
	private static function thrownByRender(array $components, string $render, Scope $scope): array
	{
		$throws = [];
		foreach ($components as $class) {
			if (!$class->hasMethod($render)) {
				continue;
			}

			$method = $class->getMethod($render, $scope);
			$declared = $method->getThrowType();
			if ($declared !== null && !$declared->isVoid()->yes()) {
				$throws[sprintf('%s::%s()', $method->getDeclaringClass()->getDisplayName(), $render)] = $declared;
			}
		}

		return $throws;
	}

	/** Whether the component was created before the read: the code around it checked or read it. */
	private function exists(Expr $read, Expr $receiver, string $name, Scope $scope): bool
	{
		$nameExpr = new String_($name);

		return ExistenceGuard::guarded($receiver, $nameExpr, $scope)
			|| PassedReads::isPassed(
				$receiver,
				$nameExpr,
				ChildRead::isByOffset($read) || RendererRead::isForm($read),
				$scope,
				$this->overridden,
			);
	}

	/**
	 * The classes whose factories a read calls: the renderers for a read of the template's own control.
	 *
	 * @return list<ClassReflection>
	 */
	private function containersOf(Expr $read, Expr $receiver, Scope $scope): array
	{
		$classes = [];
		if ($this->discovered && $receiver instanceof Variable && is_string($receiver->name)) {
			$renderers = $this->renderers->classesOf($scope, $receiver->name);
			if ($renderers === [] && $read instanceof StaticCall) {
				$renderers = $this->renderers->controlClassesOf($scope);
			}

			foreach ($renderers as $class) {
				if ($this->reflectionProvider->hasClass($class)) {
					$classes[] = $this->reflectionProvider->getClass($class);
				}
			}
		}

		return $classes !== []
			? $classes
			: TypeCombinator::removeNull($scope->getType($receiver))->getObjectClassReflections();
	}

}
