<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use Nette\Application\Request;
use Nette\Application\UI\Component;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function strncmp;
use function strtolower;

/**
 * The request parameters a presenter or a component reads by name: `getParameter('x')`, `getParameters()['x']` of a
 * receiver that may be a component or a request, in the class, its parents and its traits.
 */
final class ParameterReads
{

	private Parser $parser;

	/** @var array<string, array{list<string>, bool, bool, list<string>}> */
	private array $byClass = [];

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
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
		foreach ($this->members($class) as [$member, $file]) {
			$files[] = $file;
			$reads = $reads || $this->ofClass($member, $file)[2];
		}

		return [$reads, array_values(array_unique($files))];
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
	 * @return array{list<string>, bool, bool, list<string>} the names, whether a read is open, whether one names the
	 *                                                      action; the files of the receivers' types that are no reads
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
			return $this->byClass[$key] = [[], true, false, []]; // @codeCoverageIgnore the file PHPStan reflects a class from declares it
		}

		$names = [];
		$open = false;
		$action = false;
		$files = [];
		$offsetReads = 0;
		foreach ($finder->findInstanceOf($declaration->stmts, ArrayDimFetch::class) as $fetch) {
			if (!self::isParameters($fetch->var, null, $files)) {
				continue;
			}

			$action = $action || self::namesAction($fetch->dim);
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
				$argument = $expression->getArgs()[0]->value ?? null;
				$action = $action || self::namesAction($argument);
				if (!self::readsRequest($expression->var, $class, $files)) {
					continue;
				}

				if ($argument instanceof String_) {
					$names[] = $argument->value;
				} else {
					$open = true;
				}
			}
		}

		foreach ($declaration->getMethods() as $method) {
			$state = $method->getParams()[0]->var ?? null;
			if ($method->name->toLowerString() !== 'loadstate' || !$state instanceof Variable) {
				continue;
			}

			$open = true;
			foreach ($finder->findInstanceOf($method->stmts ?? [], ArrayDimFetch::class) as $fetch) {
				$action = $action || (
					$fetch->var instanceof Variable
					&& $fetch->var->name === $state->name
					&& self::namesAction($fetch->dim)
				);
			}
		}

		return $this->byClass[$key] = [
			array_values(array_unique($names)),
			$open || $wholeReads > 0,
			$action,
			array_values(array_unique($files)),
		];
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

	private static function namesAction(?Node $key): bool
	{
		return ($key instanceof String_ && $key->value === 'action')
			|| (
				$key instanceof ClassConstFetch
				&& $key->name instanceof Identifier
				&& in_array($key->name->toString(), ['ActionKey', 'ACTION_KEY'], true)
			);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function named(Expr $call, string $name): bool
	{
		return $call->name instanceof Identifier && $call->name->toLowerString() === $name;
	}

}
