<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use OriPhpstan\Trace\Dispatch\ArgumentPassing;
use OriPhpstan\Trace\Facts\Assumptions;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Variable;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * What the calls of a body do to a variable they take as a whole argument, by the callee's declaration: a call taking
 * it by value at each position leaves it as it is.
 */
final class PassedArguments
{

	private ArgumentPassing $passing;

	private ?VariableEffects $body = null;

	/** @var array<string, array{Assumptions, list<string>}> of the last body asked about, by class and name */
	private array $answers = [];

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->passing = new ArgumentPassing($reflectionProvider);
	}

	/**
	 * The calls of the body that never write the variable, for the questions of its control flow; one instance per body
	 * and name, so the control flow answers it once.
	 *
	 * @param ClassReflection|null $lexicalClass the class whose code the body is, null for a function or a top level
	 * @param callable(string): void $read told the file of each declaration read
	 */
	public function assumptions(
		VariableEffects $effects,
		string $name,
		?ClassReflection $lexicalClass,
		callable $read
	): Assumptions
	{
		if ($this->body !== $effects) {
			$this->body = $effects;
			$this->answers = [];
		}

		$key = ($lexicalClass === null ? '' : $lexicalClass->getName()) . '::$' . $name;
		if (!isset($this->answers[$key])) {
			$files = [];
			$assumptions = $this->computed(
				$effects,
				$name,
				$lexicalClass,
				static function (string $file) use (&$files): void {
					$files[] = $file;
				},
			);
			$this->answers[$key] = [$assumptions, $files];
		}

		[$assumptions, $files] = $this->answers[$key];
		foreach ($files as $file) {
			$read($file);
		}

		return $assumptions;
	}

	/**
	 * @param callable(string): void $read
	 */
	private function computed(
		VariableEffects $effects,
		string $name,
		?ClassReflection $lexicalClass,
		callable $read
	): Assumptions
	{
		$receiverOf = static fn (Expr $receiver): ?ClassReflection => $receiver instanceof Variable
			&& $receiver->name === 'this'
				? $lexicalClass
				: null;
		$assumptions = Assumptions::none();
		foreach ($effects->effectsOn($name) as $effect) {
			$call = $effect->getPoint()->getNode();
			if (
				$effect->getKind() !== VariableEffect::MAY_WRITE
				|| !$effect->getReason()->is(Reason::BY_REFERENCE)
				|| !$call instanceof CallLike
				|| !$this->byValue($call, $name, $effects, $lexicalClass, $receiverOf, $read)
			) {
				continue;
			}

			$assumptions = $assumptions->with($call, $name, Tier::NEVER);
		}

		return $assumptions;
	}

	/**
	 * @param callable(Expr): (ClassReflection|null) $receiverOf
	 * @param callable(string): void $read
	 */
	private function byValue(
		CallLike $call,
		string $name,
		VariableEffects $effects,
		?ClassReflection $lexicalClass,
		callable $receiverOf,
		callable $read
	): bool
	{
		$passed = false;
		$position = 0;
		foreach ($call->getRawArgs() as $arg) {
			if (!$arg instanceof Arg) {
				continue;
			}

			if ($arg->value instanceof Variable && $arg->value->name === $name) {
				if ($this->passing->declared($call, $position, $effects, $lexicalClass, $receiverOf, $read) !== false) {
					return false;
				}

				$passed = true;
			}

			$position++;
		}

		return $passed;
	}

}
