<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use Nette\Forms\Container;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Model\FormFactories;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_merge;
use function array_unique;
use function array_values;
use function class_exists;
use function constant;
use function dirname;
use function explode;
use function file_get_contents;
use function in_array;
use function interface_exists;
use function is_array;
use function is_string;
use function preg_match;
use function preg_replace;
use function sort;
use function strncmp;
use function strtolower;
use function trait_exists;

// FormFactories claims every method nette/forms declares, so the installed sources are read: a method that adds or
// removes a child, reads one lazily or runs code it is handed (directly or through another method of the package of
// that name) must be a factory, addComponent() or FOLLOWED, an add method of a container must be a factory the table
// knows, a method a body calls on its own object must be in SELF_CALLED and a claimed method returns its receiver
// exactly where the model says so, so a vendor upgrade changing any of it fails here. FormFactoriesParityTest runs
// the factories and the claimed methods.
final class FormFactoriesFreshnessTest extends BaseTestCase
{

	private const TREE_CALLS = [
		'addcomponent',
		'removecomponent',
		'offsetset',
		'offsetunset',
		'offsetget',
		'offsetexists',
		'getcomponent',
		'setparent',
		'callevent',
	];

	private const LAZY_READS = ['getcomponent', 'offsetget', 'offsetexists'];

	private const INVOKING_FUNCTIONS = ['call_user_func', 'call_user_func_array', 'func_get_args'];

	private const INVOKING_STATIC = ['invoke', 'invokeargs', 'invokesafe', 'tryinvoke'];

	// The add methods of a container or form that create no child.
	private const NOT_FACTORIES = ['addcomponent', 'adderror', 'addgroup'];

	// The overrides of nette/application's form of methods the package calls on itself, reviewed: none changes a child.
	private const REVIEWED_APPLICATION_OVERRIDES = ['beforerender', 'isanchored', 'receivehttpdata'];

	/** @var array<string, array{list<string>, bool, ClassMethod}> */
	private static array $methods = [];

	/** @var array<string, true> */
	private static array $selfCalled = [];

	public function testEveryMethodChangingATreeOrRunningHandedCodeIsModelledOrFollowed(): void
	{
		$flagged = self::flagged();
		$unmodelled = [];
		foreach ($flagged as $key => $_) {
			$method = self::reflection($key);
			if ($method === null || !FormFactories::claims($method)) {
				continue;
			}

			if (FormFactories::factory($method) === null && !FormFactories::addsComponent($method)) {
				$unmodelled[] = $key;
			}
		}

		sort($unmodelled);
		self::assertSame([], $unmodelled);
	}

	public function testEveryMethodTheBodiesCallOnThemselvesIsListed(): void
	{
		self::flagged();
		$unlisted = [];
		foreach (self::$selfCalled as $name => $_) {
			if (!in_array($name, FormFactories::SELF_CALLED, true)) {
				$unlisted[] = $name;
			}
		}

		sort($unlisted);
		self::assertSame([], $unlisted);
	}

	public function testTheApplicationFormOverridesOnlyReviewedMethods(): void
	{
		$overrides = [];
		foreach (FormFactories::REVIEWED_OVERRIDES as $class) {
			$reflection = new ReflectionClass($class);
			foreach ($reflection->getMethods() as $method) {
				$name = strtolower($method->getName());
				if (
					$method->getDeclaringClass()->getName() === $class
					&& in_array($name, FormFactories::SELF_CALLED, true)
					&& !in_array($name, self::REVIEWED_APPLICATION_OVERRIDES, true)
				) {
					$overrides[] = $class . '::' . $method->getName();
				}
			}
		}

		self::assertSame([], $overrides);
	}

	public function testEveryFollowedMethodIsOneOfThePackage(): void
	{
		foreach (FormFactories::FOLLOWED as $followed) {
			self::assertSame(1, preg_match('~^Nette\\\\Forms\\\\[\\w\\\\]+::\\w+$~', $followed), $followed);
		}
	}

	public function testEveryAddMethodOfAContainerIsAFactory(): void
	{
		$unknown = [];
		foreach ([Container::class, Form::class] as $class) {
			foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				$name = strtolower($method->getName());
				if (
					$method->getDeclaringClass()->getName() !== $class
					|| strncmp($name, 'add', 3) !== 0
					|| in_array($name, self::NOT_FACTORIES, true)
				) {
					continue;
				}

				if (FormFactories::factory($method) === null) {
					$unknown[] = $class . '::' . $method->getName();
				}
			}
		}

		self::assertSame([], $unknown);
	}

	// The tree takes the result of a claimed method as its receiver where the method declares `static`, `self` or
	// `$this` (natively or in its PHPDoc) and is not one of FormFactories::OTHER_RETURNS: such a method returns `$this`
	// or what a call of such a method on itself returns, and no other returns `$this`.
	public function testAClaimedMethodReturnsItsReceiverExactlyWhereTheModelSaysSo(): void
	{
		self::flagged();
		$wrong = [];
		foreach (self::$methods as $key => [, , $node]) {
			$method = self::reflection($key);
			if ($method === null || !FormFactories::claims($method) || FormFactories::factory($method) !== null) {
				continue;
			}

			$returns = self::returns($node->stmts ?? []);
			if (FormFactories::returnsReceiver($method)) {
				if (!self::returnsItself($method, $returns)) {
					$wrong[] = $key;
				}

				continue;
			}

			foreach ($returns as $return) {
				if ($return->expr instanceof Variable && $return->expr->name === 'this') {
					$wrong[] = $key;

					break;
				}
			}
		}

		foreach (FormFactories::OTHER_RETURNS as $other) {
			$method = self::reflection($other);
			if ($method !== null) {
				self::assertTrue(self::declaresReceiver($method), $other);
				self::assertFalse(
					self::returnsItself($method, self::returns(self::$methods[$other][2]->stmts ?? [])),
					$other,
				);
			}
		}

		sort($wrong);
		self::assertSame([], $wrong);
	}

	/**
	 * @param list<Return_> $returns
	 */
	private static function returnsItself(ReflectionMethod $method, array $returns, int $depth = 0): bool
	{
		if ($returns === [] || $depth > 8) {
			return false;
		}

		foreach ($returns as $return) {
			if (!self::isItself($method, $return->expr, $depth)) {
				return false;
			}
		}

		return true;
	}

	// `$this`, or a call on it returning itself: `$this->m()`, `parent::m()` and a chain of them
	// (`$this->setDisabled()->setOmitted(false)->setValue($value)`).
	private static function isItself(ReflectionMethod $method, ?Expr $expr, int $depth): bool
	{
		if ($expr instanceof Variable && $expr->name === 'this') {
			return true;
		}

		$callee = null;
		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& self::isItself($method, $expr->var, $depth)
		) {
			$callee = $method->getDeclaringClass()->getMethod($expr->name->toString());
		} elseif ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier
			&& strtolower($expr->class->toString()) === 'parent') {
			$parent = $method->getDeclaringClass()->getParentClass();
			$callee = $parent === false ? null : $parent->getMethod($expr->name->toString());
		}

		if ($callee === null) {
			return false;
		}

		$calleeKey = $callee->getDeclaringClass()->getName() . '::' . $callee->getName();

		return isset(self::$methods[$calleeKey])
			&& self::returnsItself($callee, self::returns(self::$methods[$calleeKey][2]->stmts ?? []), $depth + 1);
	}

	private static function declaresReceiver(ReflectionMethod $method): bool
	{
		$type = $method->getReturnType();
		if ($type instanceof ReflectionNamedType && in_array(strtolower($type->getName()), ['static', 'self'], true)) {
			return true;
		}

		return preg_match('~@return\s+(static|self|\$this)\b~', (string) $method->getDocComment()) === 1;
	}

	/**
	 * @param array<Node> $nodes
	 * @return list<Return_>
	 */
	private static function returns(array $nodes): array
	{
		$returns = [];
		foreach ($nodes as $node) {
			if ($node instanceof FunctionLike) {
				continue;
			}

			if ($node instanceof Return_) {
				$returns[] = $node;
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				foreach (is_array($sub) ? $sub : [$sub] as $child) {
					if ($child instanceof Node) {
						$returns = array_merge($returns, self::returns([$child]));
					}
				}
			}
		}

		return $returns;
	}

	/**
	 * @return array<string, true>
	 */
	public static function flagged(): array
	{
		if (self::$methods === []) {
			self::scan();
		}

		$flagged = [];
		$names = [];
		foreach (self::$methods as $key => [, $direct]) {
			if ($direct) {
				$flagged[$key] = true;
				$names[self::methodName($key)] = true;
			}
		}

		do {
			$grown = false;
			foreach (self::$methods as $key => [$calls]) {
				if (isset($flagged[$key])) {
					continue;
				}

				foreach ($calls as $call) {
					if (isset($names[$call])) {
						$flagged[$key] = true;
						$names[self::methodName($key)] = true;
						$grown = true;

						break;
					}
				}
			}
		} while ($grown);

		return $flagged;
	}

	private static function methodName(string $key): string
	{
		return strtolower((string) preg_replace('~^.*::~', '', $key));
	}

	private static function reflection(string $key): ?ReflectionMethod
	{
		[$class, $method] = explode('::', $key);
		if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
			return null;
		}

		$reflection = new ReflectionClass($class);

		return $reflection->hasMethod($method) ? $reflection->getMethod($method) : null;
	}

	private static function scan(): void
	{
		$file = (new ReflectionClass(Form::class))->getFileName();
		self::assertIsString($file);
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$finder = new NodeFinder();
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname($file)));
		foreach ($iterator as $entry) {
			if (!$entry instanceof SplFileInfo || $entry->getExtension() !== 'php') {
				continue;
			}

			$source = file_get_contents($entry->getPathname());
			self::assertIsString($source);
			$stmts = $parser->parse($source) ?? [];
			$traverser = new NodeTraverser();
			$traverser->addVisitor(new NameResolver());
			$stmts = $traverser->traverse($stmts);
			foreach ($finder->findInstanceOf($stmts, ClassLike::class) as $class) {
				if ($class->namespacedName === null) {
					continue;
				}

				foreach ($class->getMethods() as $method) {
					$calls = [];
					$direct = false;
					foreach ($finder->find($method->stmts ?? [], static fn (Node $node): bool => true) as $node) {
						foreach (self::calledOnItself($node) as $self) {
							self::$selfCalled[$self] = true;
						}

						$direct = $direct || self::changesOrInvokes($node, $class->namespacedName->toString());
						$name = self::calledName($node);
						if ($name !== null) {
							$calls[] = $name;
						}
					}

					self::$methods[$class->namespacedName->toString() . '::' . $method->name->toString()] = [
						array_values(array_unique($calls)),
						$direct,
						$method,
					];
				}
			}
		}

		self::assertNotSame([], self::$methods);
	}

	/**
	 * @return list<string>
	 */
	private static function calledOnItself(Node $node): array
	{
		$name = self::calledName($node);
		if (
			$name !== null
			&& (($node instanceof MethodCall && $node->var instanceof Variable && $node->var->name === 'this')
				|| ($node instanceof StaticCall && $node->class instanceof Name
					&& strtolower($node->class->toString()) === 'static'))
		) {
			return [$name];
		}

		$names = [];
		if (($node instanceof Assign || $node instanceof AssignRef) && self::onItself($node->var)) {
			$names[] = 'offsetset';
		} elseif ($node instanceof Unset_ || $node instanceof Isset_) {
			foreach ($node->vars as $var) {
				if (self::onItself($var)) {
					$names[] = $node instanceof Unset_ ? 'offsetunset' : 'offsetexists';
				}
			}
		} elseif (self::onItself($node)) {
			$names[] = 'offsetget';
		}

		return $names;
	}

	private static function onItself(Node $node): bool
	{
		return $node instanceof ArrayDimFetch && $node->var instanceof Variable && $node->var->name === 'this';
	}

	private static function calledName(Node $node): ?string
	{
		if (
			($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			&& $node->name instanceof Identifier
		) {
			return strtolower($node->name->toString());
		}

		return null;
	}

	private static function changesOrInvokes(Node $node, string $class): bool
	{
		$name = self::calledName($node);
		if ($name !== null) {
			if (in_array($name, self::LAZY_READS, true) && self::hasNoFactory($node, $class)) {
				return false;
			}

			if (
				in_array($name, self::TREE_CALLS, true)
				|| isset(FormFactories::FACTORIES[$name])
				|| $name === FormFactories::PROTECTION
				|| ($node instanceof MethodCall && $node->name instanceof Identifier
					&& preg_match('~^on[A-Z]~', $node->name->toString()) === 1)
			) {
				return true;
			}

			return $node instanceof StaticCall && in_array($name, self::INVOKING_STATIC, true);
		}

		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) {
			return true;
		}

		if ($node instanceof FuncCall) {
			return !$node->name instanceof Name
				|| in_array(strtolower($node->name->toString()), self::INVOKING_FUNCTIONS, true);
		}

		if ($node instanceof New_) {
			return !$node->class instanceof Name && !$node->class instanceof Node\Stmt\Class_;
		}

		if ($node instanceof Assign || $node instanceof AssignRef) {
			return $node->var instanceof ArrayDimFetch && self::isContainerOffset($node->var);
		}

		if ($node instanceof Unset_) {
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && self::isContainerOffset($var)) {
					return true;
				}
			}

			return false;
		}

		if ($node instanceof Isset_) {
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && self::isContainerOffset($var)) {
					return true;
				}
			}

			return false;
		}

		return $node instanceof ArrayDimFetch && self::isContainerOffset($node);
	}

	// A lazy read of a name no createComponent<Name>() can exist for (ContainerLazyRead): `_form_`, the tracker.
	private static function hasNoFactory(Node $call, string $class): bool
	{
		$first = $call instanceof MethodCall || $call instanceof NullsafeMethodCall
			? ($call->getArgs()[0] ?? null)
			: null;
		if (
			$first === null
			|| !$first->value instanceof ClassConstFetch
			|| !$first->value->name instanceof Identifier
		) {
			return false;
		}

		$owner = $first->value->class instanceof Name ? $first->value->class->toString() : '';
		$value = constant((in_array(strtolower($owner), ['self', 'static'], true) ? $class : $owner)
			. '::' . $first->value->name->toString());

		return is_string($value) && ContainerLazyRead::factoryMethodFor($value) === null;
	}

	private static function isContainerOffset(ArrayDimFetch $fetch): bool
	{
		return ($fetch->var instanceof Variable && $fetch->var->name === 'this')
			|| $fetch->var instanceof MethodCall
			|| $fetch->var instanceof Expr\NullsafeMethodCall;
	}

}
