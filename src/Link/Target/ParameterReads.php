<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use Nette\Application\Request;
use Nette\Application\UI\Component;
use Nette\Http\IRequest;
use OriPhpstan\Nette\Support\ActionParameter;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use function array_intersect;
use function array_merge;
use function array_unique;
use function array_values;
use function is_string;
use function strncmp;
use function strtolower;

/**
 * The request parameters a presenter or a component reads by name: `getParameter('x')`, `getParameters()['x']` of a
 * receiver that may be a component or a request, in its hierarchy and in the callees it passes `$this` to.
 */
final class ParameterReads
{

	private Parser $parser;

	private PassedReads $passed;

	/** @var array<string, array{list<string>, bool, bool, list<string>, list<string>, list<string>}> */
	private array $byClass = [];

	public function __construct(Parser $parser, ReflectionProvider $reflectionProvider)
	{
		$this->parser = $parser;
		$this->passed = new PassedReads($parser, $reflectionProvider);
	}

	/**
	 * @return array{list<string>|null, list<string>} the names read, null where a read names a parameter that cannot be
	 *                                               told or reads them all; the files the answer rests on
	 */
	public function of(ClassReflection $class): array
	{
		$names = [];
		$open = false;
		$files = [];
		foreach ($this->members($class) as [$member, $file]) {
			[$memberNames, $memberOpen, , $typedFiles] = $this->ofClass($member, $file);
			$files = [...$files, $file, ...$typedFiles];
			$names = array_merge($names, $memberNames);
			$open = $open || $memberOpen;
		}

		return [$open ? null : array_values(array_unique($names)), array_values(array_unique($files))];
	}

	/**
	 * Whether the class, its parents or its traits read the action parameter by name: `'action'` or `ActionKey`.
	 *
	 * @return array{bool, list<string>} whether they read it; the files the answer rests on
	 */
	public function readsAction(ClassReflection $class): array
	{
		$reads = false;
		$files = [];
		$passes = [];
		$parameterReads = [];
		foreach ($this->members($class) as [$member, $file]) {
			[, , $memberAction, $typedFiles, $memberPasses, $memberReads] = $this->ofClass($member, $file);
			$files = [...$files, $file, ...$typedFiles];
			$reads = $reads || $memberAction;
			$passes = [...$passes, ...$memberPasses];
			$parameterReads = [...$parameterReads, ...$memberReads];
		}

		return [$reads || array_intersect($passes, $parameterReads) !== [], array_values(array_unique($files))];
	}

	/**
	 * @return list<array{ClassReflection, string}> each with the file declaring it
	 */
	private function members(ClassReflection $class): array
	{
		$members = [];
		foreach ($this->hierarchy($class) as $member) {
			if (strncmp($member->getName(), 'Nette\\', 6) === 0) {
				continue;
			}

			$file = $member->getFileName();
			if ($file !== null) {
				$members[] = [$member, $file];
			}
		}

		return $members;
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function hierarchy(ClassReflection $class): array
	{
		$members = [];
		$queue = [$class, ...$class->getParents()];
		for ($i = 0; isset($queue[$i]); $i++) {
			$member = $queue[$i];
			if (isset($members[$member->getName()])) {
				continue;
			}

			$members[$member->getName()] = $member;
			foreach ($member->getTraits() as $trait) {
				$queue[] = $trait;
			}
		}

		return array_values($members);
	}

	/**
	 * @return array{list<string>, bool, bool, list<string>, list<string>, list<string>} the names, whether a read is
	 *     open, whether one names the action; the files of the receivers' types that are no reads and of the callees
	 *     `$this` is passed to (PassedReads); the methods the whole parameters are passed to and the parameters read at
	 *     the action (wholeParameters())
	 */
	private function ofClass(ClassReflection $class, string $file): array
	{
		$key = strtolower($class->getName());
		if (isset($this->byClass[$key])) {
			return $this->byClass[$key];
		}

		$statements = $this->parser->parseFile($file);
		$finder = new NodeFinder();
		$declaration = $finder->findFirst($statements, static fn (Node $node): bool => $node instanceof ClassLike
			&& strtolower(DeclaredNames::ofClass($node) ?? '') === $key);
		if (!$declaration instanceof ClassLike) {
			return $this->byClass[$key] = [[], true, false, [], [], []]; // @codeCoverageIgnore the file PHPStan reflects a class from declares it
		}

		$names = [];
		$open = false;
		$action = false;
		$files = [];
		$offsetReads = 0;
		$decided = ActionParameter::decidedReads($declaration->stmts);
		foreach ($finder->findInstanceOf($declaration->stmts, ArrayDimFetch::class) as $fetch) {
			if (!self::isParameters($fetch->var, null, $files)) {
				continue;
			}

			$action = $action || (ActionParameter::isKey($fetch->dim) && !$decided->contains($fetch));
			if (!self::isParameters($fetch->var, $class, $files)) {
				continue;
			}

			$offsetReads++;
			if ($fetch->dim instanceof String_) {
				$names[] = $fetch->dim->value;
			} else {
				$open = true;
			}
		}

		$wholeReads = -$offsetReads;
		foreach ($finder->findInstanceOf($declaration->stmts, Expr::class) as $expression) {
			if (self::isParameters($expression, $class, $files)) {
				$wholeReads++;
			} elseif (
				($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall)
				&& self::named($expression, 'getparameter')
			) {
				$argument = $expression->isPartialFunctionApplication()
					? null
					: ($expression->getArgs()[0]->value ?? null);
				$action = $action || (ActionParameter::isKey($argument) && !$decided->contains($expression));
				if (!self::readsRequest($expression->var, $class, $files)) {
					continue;
				}

				if ($argument instanceof String_) {
					$names[] = $argument->value;
				} else {
					$open = true;
				}
			} elseif (
				($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall)
				&& self::named($expression, 'getquery')
			) {
				$argument = $expression->isPartialFunctionApplication()
					? null
					: ($expression->getArgs()[0]->value ?? null);
				if ($argument instanceof String_) {
					$names[] = $argument->value;
				} elseif ($argument !== null || self::isHttpRequest($expression->var, $class)) {
					$open = true;
				}
			}
		}

		[$passedNames, $passedOpen, $passedAction, $passedFiles] = $this->passed->of($class, $declaration);
		$names = [...$names, ...$passedNames];
		$open = $open || $passedOpen;
		$action = $action || $passedAction;
		$files = [...$files, ...$passedFiles];

		$passes = [];
		$parameterReads = [];
		foreach ($declaration->getMethods() as $method) {
			$loadState = $method->name->toLowerString() === 'loadstate';
			$open = $open || $loadState;
			[$methodAction, $methodPasses, $methodReads] = self::wholeParameters($method, $finder, $loadState);
			$action = $action || $methodAction;
			$passes = [...$passes, ...$methodPasses];
			$parameterReads = [...$parameterReads, ...$methodReads];
		}

		return $this->byClass[$key] = [
			array_values(array_unique($names)),
			$open || $wholeReads > 0,
			$action,
			array_values(array_unique($files)),
			$passes,
			$parameterReads,
		];
	}

	/**
	 * How a method holds the whole parameters: in a local assigned them, in the parameter of loadState(), or in the
	 * parameter of a method it passes them to.
	 *
	 * @return array{bool, list<string>, list<string>} whether an offset of a local or of loadState()'s parameter names
	 *     the action; the method parameters the method passes them to (`name#position`, `name$parameter`); its own
	 *     parameters an offset of which names the action, in the same form
	 */
	private static function wholeParameters(ClassMethod $method, NodeFinder $finder, bool $loadState): array
	{
		$none = [];
		$holders = [];
		$parameters = [];
		foreach ($method->getParams() as $position => $parameter) {
			if ($parameter->var instanceof Variable && is_string($parameter->var->name)) {
				$parameters[$parameter->var->name] = $position;
				if ($loadState && $position === 0) {
					$holders[$parameter->var->name] = true;
				}
			}
		}

		$statements = $method->stmts ?? [];
		foreach ($finder->findInstanceOf($statements, Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& is_string($assign->var->name)
				&& self::isParameters($assign->expr, null, $none)
			) {
				$holders[$assign->var->name] = true;
			}
		}

		$name = $method->name->toLowerString();
		$action = false;
		$reads = [];
		foreach ($finder->findInstanceOf($statements, ArrayDimFetch::class) as $fetch) {
			if (
				!$fetch->var instanceof Variable
				|| !is_string($fetch->var->name)
				|| !ActionParameter::isKey($fetch->dim)
			) {
				continue;
			}

			$local = $fetch->var->name;
			$action = $action || isset($holders[$local]);
			if (isset($parameters[$local])) {
				$reads[] = $name . '#' . $parameters[$local];
				$reads[] = $name . '$' . $local;
			}
		}

		$passes = [];
		foreach ($finder->findInstanceOf($statements, CallLike::class) as $call) {
			if (
				!($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall)
				|| !$call->name instanceof Identifier
			) {
				continue;
			}

			$target = $call->name->toLowerString();
			foreach ($call->getRawArgs() as $position => $argument) {
				if (!$argument instanceof Arg) {
					continue;
				}

				$passed = $argument->value instanceof Variable && is_string($argument->value->name)
					? isset($holders[$argument->value->name])
					: self::isParameters($argument->value, null, $none);
				if ($passed) {
					$passes[] = $argument->name === null
						? $target . '#' . $position
						: $target . '$' . $argument->name->toString();
				}
			}
		}

		return [$action, $passes, $reads];
	}

	/**
	 * Whether an expression gives the parameters of a request: `getParameters()` of a receiver that may hold one, or
	 * `$this->params`; with no class, of any receiver.
	 *
	 * @param list<string> $files
	 */
	private static function isParameters(Expr $expression, ?ClassReflection $class, array &$files): bool
	{
		if ($expression instanceof PropertyFetch) {
			return $expression->var instanceof Variable
				&& $expression->var->name === 'this'
				&& $expression->name instanceof Identifier
				&& $expression->name->toString() === 'params';
		}

		return ($expression instanceof MethodCall || $expression instanceof NullsafeMethodCall)
			&& self::named($expression, 'getparameters')
			&& ($class === null || self::readsRequest($expression->var, $class, $files));
	}

	/**
	 * Whether a receiver of getParameter() or getParameters() may be a component or a request: anything but `$this->m()`
	 * or `$this->p` whose declared type is neither.
	 *
	 * @param list<string> $files the files of the classes a receiver which is neither is typed by, and their ancestors'
	 */
	private static function readsRequest(Expr $receiver, ClassReflection $class, array &$files): bool
	{
		if (
			!($receiver instanceof MethodCall || $receiver instanceof PropertyFetch)
			|| !$receiver->var instanceof Variable
			|| $receiver->var->name !== 'this'
			|| !$receiver->name instanceof Identifier
		) {
			return true;
		}

		$name = $receiver->name->toString();
		if ($receiver instanceof MethodCall) {
			if (!$class->hasNativeMethod($name)) {
				return true;
			}

			$types = [];
			foreach ($class->getNativeMethod($name)->getVariants() as $variant) {
				$types[] = $variant->getReturnType();
			}

			$type = TypeCombinator::union(...$types);
		} else {
			if (!$class->hasNativeProperty($name)) {
				return true;
			}

			$type = $class->getNativeProperty($name)->getReadableType();
		}

		foreach ([Component::class, Request::class] as $request) {
			if (!(new ObjectType($request))->isSuperTypeOf($type)->no()) {
				return true;
			}
		}

		foreach ($type->getObjectClassReflections() as $typed) {
			foreach ([$typed, ...$typed->getParents(), ...$typed->getInterfaces()] as $ancestor) {
				$file = $ancestor->getFileName();
				if ($file !== null) {
					$files[] = $file;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a receiver of getQuery() is the HTTP request by its name or type: `getHttpRequest()`, a property of `$this`
	 * that may hold one.
	 */
	private static function isHttpRequest(Expr $receiver, ClassReflection $class): bool
	{
		if ($receiver instanceof MethodCall) {
			return self::named($receiver, 'gethttprequest');
		}

		return $receiver instanceof PropertyFetch
			&& $receiver->var instanceof Variable
			&& $receiver->var->name === 'this'
			&& $receiver->name instanceof Identifier
			&& $class->hasNativeProperty($receiver->name->toString())
			&& (new ObjectType(IRequest::class))
			->isSuperTypeOf($class->getNativeProperty($receiver->name->toString())->getReadableType())
			->yes();
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function named(Expr $call, string $name): bool
	{
		return $call->name instanceof Identifier && $call->name->toLowerString() === $name;
	}

}
