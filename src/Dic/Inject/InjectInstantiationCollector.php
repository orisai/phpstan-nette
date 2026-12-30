<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use Nette\DI\Container;
use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use function strtolower;

/**
 * Where first-party code creates an object of a class that has inject members, which no container injects: `new C(…)`
 * and `$container->createInstance(C::class)`; test code of a project is not counted.
 *
 * @phpstan-type Instantiation array{list<string>, string}
 *
 * @implements Collector<Node, Instantiation>
 */
final class InjectInstantiationCollector implements Collector
{

	private ContainerInjections $injections;

	private TestCode $testCode;

	public function __construct(ContainerInjections $injections, TestCode $testCode)
	{
		$this->injections = $injections;
		$this->testCode = $testCode;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return Instantiation|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		if (!$node instanceof New_ && !$node instanceof MethodCall) {
			return null;
		}

		if (!$this->injections->isActive() || $this->testCode->isExcluded($scope->getFile())) {
			return null;
		}

		$class = $node instanceof New_ ? $this->created($node, $scope) : $this->instantiated($node, $scope);
		if ($class === null || $class->isAbstract() || $class->isInterface() || !InjectMembers::has($class)) {
			return null;
		}

		$names = [strtolower($class->getName())];
		foreach ($class->getParentClassesNames() as $parent) {
			$names[] = strtolower($parent);
		}

		$where = $scope->getFunctionName() ?? '';
		if ($scope->isInClass() && $scope->getFunctionName() !== null) {
			$where = $scope->getClassReflection()->getDisplayName() . '::' . $scope->getFunctionName() . '()';
		}

		return SentText::encode([$names, $where]);
	}

	private function created(New_ $new, Scope $scope): ?ClassReflection
	{
		if (!$new->class instanceof Name) {
			return null;
		}

		$classes = $scope->getType($new)->getObjectClassReflections();

		return isset($classes[0]) && !isset($classes[1]) ? $classes[0] : null;
	}

	private function instantiated(MethodCall $call, Scope $scope): ?ClassReflection
	{
		if (
			!$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'createinstance'
			|| !(new ObjectType(Container::class))->isSuperTypeOf($scope->getType($call->var))->yes()
			|| !isset($call->getArgs()[0])
		) {
			return null;
		}

		$classes = [];
		foreach ($scope->getType($call->getArgs()[0]->value)->getConstantStrings() as $string) {
			$classes = [...$classes, ...$string->getClassStringObjectType()->getObjectClassReflections()];
		}

		return isset($classes[0]) && !isset($classes[1]) ? $classes[0] : null;
	}

}
