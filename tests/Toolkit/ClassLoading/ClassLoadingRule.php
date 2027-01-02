<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit\ClassLoading;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_key_exists;
use function in_array;
use function preg_match;
use function sprintf;
use function strlen;
use function strncmp;
use function strpos;

/**
 * Reports what makes PHP load a class named by a value: a class of the analysed project is asked of PHPStan's
 * reflection. Classes of the libraries, PHPStan and Composer may be loaded, and an object's class is loaded already.
 *
 * @implements Rule<Expr>
 */
final class ClassLoadingRule implements Rule
{

	private const OWN = '~^\\\\?(?:OriPhpstan|PHPStan|_PHPStan_\w+|PhpParser|Composer)\\\\~';

	/** The position of the argument saying whether to load, and whether PHP does without it; null loads always. */
	private const FUNCTIONS = [
		'class_exists' => [1, true],
		'class_implements' => [1, true],
		'class_parents' => [1, true],
		'class_uses' => [1, true],
		'enum_exists' => [1, true],
		'get_class_methods' => null,
		'get_class_vars' => null,
		'get_parent_class' => null,
		'interface_exists' => [1, true],
		'is_a' => [2, false],
		'is_callable' => null,
		'is_subclass_of' => [2, true],
		'method_exists' => null,
		'property_exists' => null,
		'spl_autoload_call' => null,
		'trait_exists' => [1, true],
	];

	private const REFLECTIONS = [
		'ReflectionClass',
		'ReflectionClassConstant',
		'ReflectionEnum',
		'ReflectionEnumBackedCase',
		'ReflectionEnumUnitCase',
		'ReflectionMethod',
		'ReflectionParameter',
		'ReflectionProperty',
	];

	/** PHPStan's reflection evaluates these by loading the enums and classes the expression names. */
	private const EVALUATING = [
		'ReflectionAttribute' => ['newInstance'],
		'ReflectionClass' => [
			'getConstant',
			'getConstants',
			'getDefaultProperties',
			'getStaticProperties',
			'getStaticPropertyValue',
			'newInstance',
			'newInstanceArgs',
			'newInstanceWithoutConstructor',
		],
		'ReflectionClassConstant' => ['getValue'],
		'ReflectionParameter' => ['getDefaultValue'],
		'ReflectionProperty' => ['getDefaultValue'],
	];

	private string $directory;

	public function __construct(string $directory)
	{
		$this->directory = $directory;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (strncmp($scope->getFile(), $this->directory, strlen($this->directory)) !== 0) {
			return [];
		}

		$what = $this->loading($node, $scope);

		return $what === null
			? []
			: [
				RuleErrorBuilder::message(
					sprintf('%s may load a class of the analysed project, ask PHPStan\'s reflection.', $what),
				)->identifier('orisai.classLoading')->build(),
			];
	}

	private function loading(Expr $node, Scope $scope): ?string
	{
		if ($node instanceof FuncCall) {
			return $node->name instanceof Name ? $this->loadingFunction($node, $node->name, $scope) : null;
		}

		if ($node instanceof MethodCall) {
			return $this->evaluating($node, $scope);
		}

		if ($node instanceof New_ && $node->class instanceof Name) {
			$name = $node->class->toString();

			return in_array($name, self::REFLECTIONS, true) && self::namesAForeignClass($node, $scope)
				? 'new ' . $name . '()'
				: null;
		}

		if (
			($node instanceof New_
				|| $node instanceof StaticCall
				|| $node instanceof StaticPropertyFetch
				|| $node instanceof ClassConstFetch)
			&& $node->class instanceof Expr
			&& self::isForeign($scope->getType($node->class))
		) {
			return 'A class named by an expression';
		}

		return null;
	}

	private function loadingFunction(FuncCall $call, Name $name, Scope $scope): ?string
	{
		$function = $name->toLowerString();
		if ($function === 'constant' || $function === 'defined') {
			$arg = $call->getArgs()[0] ?? null;
			$constants = $arg !== null ? $scope->getType($arg->value)->getConstantStrings() : [];
			foreach ($constants as $constant) {
				if (strpos($constant->getValue(), '::') !== false) {
					return $function . '()';
				}
			}

			return $constants === [] ? $function . '()' : null;
		}

		if (!array_key_exists($function, self::FUNCTIONS)) {
			return null;
		}

		$switch = self::FUNCTIONS[$function];
		if ($switch !== null) {
			$loads = $call->getArgs()[$switch[0]] ?? null;
			if ($loads === null ? !$switch[1] : $scope->getType($loads->value)->isFalse()->yes()) {
				return null;
			}
		}

		return self::namesAForeignClass($call, $scope) ? $function . '()' : null;
	}

	private function evaluating(MethodCall $call, Scope $scope): ?string
	{
		if (!$call->name instanceof Identifier) {
			return null;
		}

		foreach (self::EVALUATING as $class => $methods) {
			if (
				in_array($call->name->toString(), $methods, true)
				&& (new ObjectType($class))->isSuperTypeOf($scope->getType($call->var))->yes()
			) {
				return $class . '::' . $call->name->toString() . '()';
			}
		}

		return null;
	}

	private static function namesAForeignClass(CallLike $call, Scope $scope): bool
	{
		$arg = $call->getArgs()[0] ?? null;

		return $arg === null || self::isForeign($scope->getType($arg->value));
	}

	private static function isForeign(Type $type): bool
	{
		if ($type->isObject()->yes()) {
			return false;
		}

		$names = $type->getConstantStrings();
		foreach ($names as $name) {
			if (preg_match(self::OWN, $name->getValue()) !== 1) {
				return true;
			}
		}

		return $names === [];
	}

}
