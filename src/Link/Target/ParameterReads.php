<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function strncmp;
use function strtolower;

/**
 * The request parameters a presenter or a component reads by name: `getParameter('x')`, `getParameters()['x']`, in the
 * class, its parents and its traits.
 */
final class ParameterReads
{

	private Parser $parser;

	/** @var array<string, array{list<string>, bool, bool}> */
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
			$files[] = $file;
			[$memberNames, $memberOpen] = $this->ofClass($member, $file);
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
	 * @return array{list<string>, bool, bool} the names, whether a read is open, whether one names the action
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
			return $this->byClass[$key] = [[], true, false]; // @codeCoverageIgnore the file PHPStan reflects a class from declares it
		}

		$names = [];
		$open = false;
		$action = false;
		$offsetReads = 0;
		foreach ($finder->findInstanceOf($declaration->stmts, ArrayDimFetch::class) as $fetch) {
			if (!$fetch->var instanceof MethodCall || !self::named($fetch->var, 'getparameters')) {
				continue;
			}

			$offsetReads++;
			$action = $action || self::namesAction($fetch->dim);
			if ($fetch->dim instanceof String_) {
				$names[] = $fetch->dim->value;
			} else {
				$open = true;
			}
		}

		$wholeReads = -$offsetReads;
		foreach ($finder->findInstanceOf($declaration->stmts, MethodCall::class) as $call) {
			if (self::named($call, 'getparameters')) {
				$wholeReads++;
			} elseif (self::named($call, 'getparameter')) {
				$argument = $call->getArgs()[0]->value ?? null;
				$action = $action || self::namesAction($argument);
				if ($argument instanceof String_) {
					$names[] = $argument->value;
				} else {
					$open = true;
				}
			}
		}

		return $this->byClass[$key] = [array_values(array_unique($names)), $open || $wholeReads > 0, $action];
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

	private static function named(MethodCall $call, string $name): bool
	{
		return $call->name instanceof Identifier && $call->name->toLowerString() === $name;
	}

}
