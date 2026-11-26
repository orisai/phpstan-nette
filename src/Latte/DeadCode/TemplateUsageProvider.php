<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\DeadCode;

use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\Template;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use function array_keys;
use function assert;
use function in_array;
use function is_string;
use function ltrim;
use function sort;
use function sprintf;
use function strtolower;
use const SORT_STRING;

// Template properties for shipmonk/dead-code-detector: a variable a compiled template reads is a read of the public
// property of that name on every template class the template may be rendered with (its own and every template's above
// it, by `{templateType}` and by the renderers' template classes); the properties Nette's TemplateFactory sets are
// written; and the literal keys of setParameters(), add(), render() and renderToString() on a template are written as
// `$template->x = …` would be.
final class TemplateUsageProvider implements MemberUsageProvider
{

	private const WRITING_METHODS = ['setparameters' => 0, 'add' => 0, 'render' => 1, 'rendertostring' => 1];

	private ConfigurationGuard $guard;

	private LatteUniverse $universe;

	private TemplateEdgeIndex $edgeIndex;

	private TemplateNeighbourhood $neighbourhood;

	private FactoryProvidedVars $factoryProvidedVars;

	private ReflectionProvider $reflectionProvider;

	private FirstPartyPaths $firstPartyPaths;

	/** @var array<string, list<string>> */
	private array $templateClasses = [];

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		ConfigurationGuard $guard,
		LatteUniverse $universe,
		TemplateEdgeIndex $edgeIndex,
		TemplateNeighbourhood $neighbourhood,
		FactoryProvidedVars $factoryProvidedVars,
		ReflectionProvider $reflectionProvider,
		array $firstPartyPaths
	)
	{
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->guard = $guard;
		$this->universe = $universe;
		$this->edgeIndex = $edgeIndex;
		$this->neighbourhood = $neighbourhood;
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return list<ClassPropertyUsage>
	 */
	public function getUsages(Node $node, Scope $scope): array
	{
		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			return $this->parameterWrites($node, $scope);
		}

		if (!$node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return [];
		}

		if (!TemplatePath::is($scope->getFile())) {
			return $this->factoryWrites($node->getClassReflection());
		}

		$this->guard->validate();
		if (!$this->guard->isLatteEnabled()) {
			return [];
		}

		assert($scope instanceof DependencyTracker);

		return $this->templateReads($node, $scope);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return list<ClassPropertyUsage>
	 */
	private function templateReads(InClassNode $node, Scope $scope): array
	{
		$relativePath = $this->universe->relativePath($scope->getFile());
		$names = TemplateVariableReads::of($node->getOriginalNode()->stmts);
		$note = VirtualUsageData::withNote(sprintf('Read by template %s', $relativePath));
		$usages = [];
		$seen = [];
		foreach ($this->templateClassesOf($relativePath) as $className) {
			$class = $this->reflectionProvider->getClass($className);
			foreach ([$class, ...$class->getParents()] as $level) {
				$file = $level->getFileName();
				if ($file !== null && $this->firstPartyPaths->contains($file)) {
					$scope->trackFileDependency($file);
				}
			}

			$native = $class->getNativeReflection();
			foreach ($names as $name) {
				if (!$native->hasProperty($name)) {
					continue;
				}

				$property = $native->getProperty($name);
				$declaring = $property->getDeclaringClass()->getName();
				if (!$property->isPublic() || $property->isStatic() || isset($seen[$declaring][$name])) {
					continue;
				}

				$seen[$declaring][$name] = true;
				$usages[] = new ClassPropertyUsage(
					UsageOrigin::createVirtual($this, $note),
					new ClassPropertyRef($declaring, $name, false),
					AccessType::READ,
				);
			}
		}

		return $usages;
	}

	// The template classes a template may be rendered with: its own `{templateType}` and its renderers' template
	// classes, and those of every template above it (an includer, a view of a layout), whose variables reach it.

	/**
	 * @return list<string>
	 */
	private function templateClassesOf(string $relativePath): array
	{
		if (isset($this->templateClasses[$relativePath])) {
			return $this->templateClasses[$relativePath];
		}

		$classes = [];
		foreach ([$relativePath, ...$this->neighbourhood->ancestors($relativePath)] as $template) {
			$declared = $this->edgeIndex->declarationsFor(
				$this->universe->absolutePath($template),
			)->getTemplateTypeClass();
			$candidates = $this->factoryProvidedVars->templateClassesFor($template);
			if ($declared !== null) {
				$candidates[] = ltrim($declared, '\\');
			}

			foreach ($candidates as $candidate) {
				if (
					$this->reflectionProvider->hasClass($candidate)
					&& !$this->reflectionProvider->getClass($candidate)->isInterface()
				) {
					$classes[$this->reflectionProvider->getClass($candidate)->getName()] = true;
				}
			}
		}

		$classes = array_keys($classes);
		sort($classes, SORT_STRING);

		return $this->templateClasses[$relativePath] = $classes;
	}

	/**
	 * @return list<ClassPropertyUsage>
	 */
	private function factoryWrites(ClassReflection $class): array
	{
		if (!$class->is(Template::class)) {
			return [];
		}

		$native = $class->getNativeReflection();
		$note = VirtualUsageData::withNote('Set by the Nette template factory');
		$usages = [];
		foreach (FactoryProvidedVars::VARIABLES as $name) {
			if (!$native->hasProperty($name)) {
				continue;
			}

			$property = $native->getProperty($name);
			if ($property->getDeclaringClass()->getName() !== $class->getName() || $property->isStatic()) {
				continue;
			}

			$usages[] = new ClassPropertyUsage(
				UsageOrigin::createVirtual($this, $note),
				new ClassPropertyRef($class->getName(), $name, false),
				AccessType::WRITE,
			);
		}

		return $usages;
	}

	// Template::setParameters() and add() write each key as a property, render() and renderToString() pass their
	// parameters to setParameters(): a literal key is the write `$template->key = …` of the receiver's classes.

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 * @return list<ClassPropertyUsage>
	 */
	private function parameterWrites(Node $call, Scope $scope): array
	{
		if (!$call->name instanceof Identifier) {
			return [];
		}

		$method = strtolower($call->name->toString());
		if (!isset(self::WRITING_METHODS[$method])) {
			return [];
		}

		$receivers = [];
		foreach (TypeCombinator::removeNull($scope->getType($call->var))->getObjectClassReflections() as $receiver) {
			if ($receiver->is(UiTemplate::class)) {
				$receivers[] = $receiver;
			}
		}

		if ($receivers === []) {
			return [];
		}

		$names = $this->writtenNames($method, $call->getArgs(), $scope);
		$usages = [];
		foreach ($receivers as $receiver) {
			foreach ($names as $name) {
				$usages[] = new ClassPropertyUsage(
					UsageOrigin::createRegular($call, $scope),
					new ClassPropertyRef($receiver->getName(), $name, !$receiver->isFinalByKeyword()),
					AccessType::WRITE,
				);
			}
		}

		return $usages;
	}

	/**
	 * @param array<Arg> $args
	 * @return list<string>
	 */
	private function writtenNames(string $method, array $args, Scope $scope): array
	{
		$arg = $args[self::WRITING_METHODS[$method] ?? 0] ?? null;
		if ($arg === null || $arg->unpack) {
			return [];
		}

		if ($method === 'add') {
			$names = [];
			foreach ($scope->getType($arg->value)->getConstantStrings() as $name) {
				$names[] = $name->getValue();
			}

			return $names;
		}

		$names = [];
		foreach ($scope->getType($arg->value)->getConstantArrays() as $array) {
			foreach ($array->getKeyTypes() as $key) {
				$value = $key->getValue();
				if (is_string($value) && !in_array($value, $names, true)) {
					$names[] = $value;
				}
			}
		}

		return $names;
	}

}
