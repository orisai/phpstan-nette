<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_values;
use function count;
use function spl_object_id;

final class ComponentAccessTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private Parser $parser;

	private ComponentClassResolver $resolver;

	/** @var array<string, true> */
	private array $resolving = [];

	/** @var array<string, list<Class_>> */
	private array $classes = [];

	private ?string $currentFile = null;

	/**
	 * @param list<string> $analysedPaths
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		Parser $parser,
		Parser $richParser,
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		ShapeSelection $selection,
		array $analysedPaths = []
	)
	{
		// PHPStan builds type extensions with the container, before the reflection provider knows the
		// analysed paths (and in the stub validator's container too), so validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->resolver = new ComponentClassResolver($cache, $catalogReader, $richParser, $selection, $analysedPaths);
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || !$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		return $this->cache->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		$this->evictOnFileChange($scope->getFile());

		if (!$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		$this->guard->validate();

		$names = $scope->getType($expr->dim)->getConstantStrings();
		if (count($names) !== 1) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			// phpstan-nette compatibility — load-bearing, do not change to a DynamicMethodReturnTypeExtension:
			// PHPStan 2.1.x UNIONS the non-null results of ALL matching DynamicMethodReturnTypeExtensions, and
			// phpstan-nette's ComponentModelArrayAccessDynamicReturnTypeExtension already types $container['x'].
			// ExpressionTypeResolverExtension runs first and short-circuits on the first non-null. Re-entering
			// $scope->getType($expr) under the guard yields phpstan-nette/native's own answer; we act ONLY when
			// that is exactly bare Nette\ComponentModel\IComponent (phpstan-nette bailed = the real case), so we
			// cleanly OVERRIDE only there and otherwise DEFER (no regression to already-resolved components).
			$would = $scope->getType($expr);
			$read = $this->offsetGetType($expr, $scope, $would);
			if ($read !== null) {
				return $read;
			}

			if (!$would->equals(new ObjectType(IComponent::class))) {
				return null;
			}

			$ownerClass = $this->ownerClass($scope);
			if ($ownerClass === null) {
				return null;
			}

			$var = $expr->var;
			$root = $var instanceof ArrayDimFetch ? $var->var : $var;
			if (!$root instanceof Variable || $root->name !== 'this') {
				return null;
			}

			if ($var instanceof ArrayDimFetch && $var->dim !== null) {
				$outer = $scope->getType($var->dim)->getConstantStrings();
				if (count($outer) !== 1) {
					return null;
				}

				$childClass = $this->resolver->resolveChildClass(
					$ownerClass,
					$outer[0]->getValue(),
					$names[0]->getValue(),
					$scope,
				);

				return $childClass === null ? null : new ObjectType($childClass);
			}

			$class = $this->resolver->resolveComponentClass($ownerClass, $names[0]->getValue(), $scope);
			if ($class !== null) {
				return new ObjectType($class);
			}

			$ownChild = $this->resolver->resolveOwnChildClass($ownerClass, $names[0]->getValue(), $scope);

			return $ownChild === null ? null : new ObjectType($ownChild);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	// PHPStan 2.3 narrows isset($c['x']) through Type::getOffsetValueType(), which never asks the offsetGet()
	// dynamic return type extensions, and later reads of the offset keep that answer: the declared
	// IComponent. The plain read's answer is the offsetGet() call's.
	private function offsetGetType(ArrayDimFetch $expr, Scope $scope, Type $would): ?Type
	{
		if ($expr->dim === null || $would->getObjectClassNames() !== [IComponent::class]) {
			return null;
		}

		$read = $scope->getType(new MethodCall($expr->var, new Identifier('offsetGet'), [new Arg($expr->dim)]));
		$component = new ObjectType(IComponent::class);
		if ($read->equals($component) || !$component->isSuperTypeOf($read)->yes()) {
			return null;
		}

		return $read;
	}

	private function evictOnFileChange(string $file): void
	{
		if ($this->currentFile === $file) {
			return;
		}

		$this->currentFile = $file;
		$this->classes = [];
		$this->resolver->clear();
	}

	private function ownerClass(Scope $scope): ?Class_
	{
		if (!$scope->isInClass()) {
			return null;
		}

		$reflection = $scope->getClassReflection();
		$file = $scope->getFile();
		if (!isset($this->classes[$file])) {
			$this->classes[$file] = array_values((new NodeFinder())->findInstanceOf(
				$this->parser->parseFile($file),
				Class_::class,
			));
		}

		foreach ($this->classes[$file] as $class) {
			if (isset($class->namespacedName) && $class->namespacedName->toString() === $reflection->getName()) {
				return $class;
			}
		}

		return null;
	}

}
