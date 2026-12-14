<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\FinalityAnswer;
use OriPhpstan\Trace\VendorBoundary;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use function array_values;
use function in_array;
use function strtolower;

/**
 * Whether a late-bound call of a trace may run an override the trace does not read, one per trace: where the class
 * hierarchy knows a scanned subclass declaring the method or a counted test double replacing it.
 */
final class HierarchyOverrides
{

	private ?Finality $finality;

	private VendorBoundary $boundary;

	/** @var array<string, array{string, string}> */
	private array $valueDependencies = [];

	/** @var array<string, string> */
	private array $tips = [];

	/** @var (callable(string, string): void)|null */
	private $onDependency;

	/** @var array<string, array{bool, array{string, string}|null}> */
	private array $packageOverrides = [];

	/** @var array{string, list<string>}|null */
	private ?array $exact;

	/**
	 * @param (callable(string, string): void)|null $onDependency
	 * @param array{string, list<string>}|null $exact
	 */
	public function __construct(
		?Finality $finality,
		VendorBoundary $boundary,
		?callable $onDependency = null,
		?array $exact = null
	)
	{
		$this->finality = $finality;
		$this->boundary = $boundary;
		$this->onDependency = $onDependency;
		$this->exact = $exact;
	}

	/**
	 * The class an alias of the scanned code stands for: PHPStan may reflect the declaration of the alias's name that
	 * never runs; the trace depends on the resolution.
	 */
	public function canonical(ClassReflection $class): ClassReflection
	{
		if ($this->finality === null || $class->isAnonymous()) {
			return $class;
		}

		$this->depend($this->finality->aliasDependency($class->getName()));

		return $this->finality->canonicalClass($class);
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		if (
			$target->isPrivate()
			|| $target->isFinal()
			|| $receiver->isFinalByKeyword()
			|| $receiver->isAnonymous()
			|| $receiver->isEnum()
			|| $this->isExact($target, $receiver, $frame)
		) {
			return false;
		}

		if ($target->isAbstract()) {
			$file = $target->getFileName();

			return $file !== false && $this->boundary->isFirstParty($file);
		}

		if ($this->finality === null) {
			return false;
		}

		$consumer = self::consumer($receiver, $frame);
		$this->depend($this->finality->dependency($receiver, $consumer));
		$answer = $this->finality->ofMethod($receiver, $target->getName(), $consumer);
		$file = $target->getFileName();
		if ($this->closed($answer, $file !== false && $this->boundary->isFirstParty($file))) {
			return false;
		}

		return self::subclassed($answer);
	}

	/**
	 * Whether code the scanned set holds may implement the interface's method (a scanned class implementing it, or a
	 * counted test double), so that a call of it may run that code instead of a generated factory's.
	 */
	public function implemented(ClassReflection $interface, string $method, ?Frame $frame): bool
	{
		if ($this->finality === null) {
			return false;
		}

		$consumer = self::consumer($interface, $frame);
		$this->depend($this->finality->dependency($interface, $consumer));

		return self::subclassed($this->finality->ofMethod($interface, $method, $consumer));
	}

	/**
	 * Whether an override proven by a scanned subclass may only take away what the overridden body adds (an open
	 * project), not open the values it is handed.
	 */
	public function strict(): bool
	{
		return $this->finality !== null && !$this->finality->isClosedProject();
	}

	/**
	 * Whether a subclass of the receiver may override a method of nette/forms the package's own bodies call on their
	 * object, so that a body the forms model claims would run the override instead.
	 */
	public function mayOverridePackage(ClassReflection $receiver, ?Frame $frame): bool
	{
		if (
			$this->finality === null
			|| $receiver->isFinalByKeyword()
			|| $receiver->isAnonymous()
			|| $receiver->isEnum()
		) {
			return false;
		}

		$name = $receiver->getName();
		if (isset($this->packageOverrides[$name])) {
			$this->depend($this->packageOverrides[$name][1]);

			return $this->packageOverrides[$name][0];
		}

		$consumer = self::consumer($receiver, $frame);
		$dependency = $this->finality->dependency($receiver, $consumer);
		$this->depend($dependency);
		$answer = $this->finality->ofClass($receiver, $consumer);
		if ($this->closed($answer, false)) {
			$overrides = false;
		} elseif ($answer->getReason() !== FinalityAnswer::EXTENDED) {
			$overrides = self::subclassed($answer);
		} else {
			$overrides = false;
			foreach (FormFactories::SELF_CALLED as $method) {
				if (
					$receiver->hasNativeMethod($method)
					&& self::subclassed($this->finality->ofMethod($receiver, $method, $consumer))
				) {
					$overrides = true;

					break;
				}
			}
		}

		$this->packageOverrides[$name] = [$overrides, $dependency];

		return $overrides;
	}

	/**
	 * The class `static` names in the frame where what is read through it (its constant or its name) cannot differ in a
	 * subclass; null where a scanned subclass of the closed project may be the class with a different answer.
	 */
	public static function lateStatic(?self $overrides, Frame $frame, ?string $constant = null): ?ClassReflection
	{
		$lexical = $frame->getLexicalClass();
		$entry = $frame->isFree() ? $lexical : $frame->getEntryClass();
		$class = $entry->is($lexical->getName()) ? $entry : $lexical;
		if ($class->isFinalByKeyword() || $class->isAnonymous() || $class->isEnum()) {
			return $class;
		}

		if ($constant !== null && $class->hasConstant($constant)) {
			$reflection = $class->getConstant($constant);
			if ($reflection->isPrivate() || $reflection->isFinal()) {
				return $class;
			}
		}

		$finality = $overrides === null ? null : $overrides->finality;
		if ($overrides === null || $finality === null) {
			return $class;
		}

		$consumer = self::consumer($class, $frame);
		$overrides->depend($finality->dependency($class, $consumer));
		$answer = $constant === null
			? $finality->ofClass($class, $consumer)
			: $finality->ofConstant($class, $constant, $consumer);
		$file = $class->getFileName();
		if ($overrides->closed($answer, $file !== null && $overrides->boundary->isFirstParty($file))) {
			return $class;
		}

		return self::subclassed($answer) ? null : $class;
	}

	/**
	 * A trace of an object of exactly the class whose overrides of the methods (lowercase) are judged one by one: a
	 * call of one of them on the traced object runs the class's own.
	 */
	private function isExact(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->exact !== null
			&& !$frame->isFree()
			&& $frame->getEntryClass()->getName() === $this->exact[0]
			&& $receiver->getName() === $this->exact[0]
			&& in_array(strtolower($target->getName()), $this->exact[1], true);
	}

	private static function consumer(ClassReflection $receiver, ?Frame $frame): ?string
	{
		return ($frame === null || $frame->isFree() ? null : $frame->getEntryClass()->getFileName())
			?? $receiver->getFileName();
	}

	/**
	 * @param array{string, string}|null $dependency
	 */
	private function depend(?array $dependency): void
	{
		if ($dependency === null) {
			return;
		}

		$this->valueDependencies[$dependency[0] . "\0" . $dependency[1]] = $dependency;
		if ($this->onDependency !== null) {
			($this->onDependency)($dependency[0], $dependency[1]);
		}
	}

	/**
	 * Whether the answer is final, keeping its tip where stated: a tip names only first-party code, an answer about a
	 * member of the framework or a vendor package rules the same, silently.
	 */
	private function closed(FinalityAnswer $answer, bool $stated): bool
	{
		if (!$answer->isFinal()) {
			return false;
		}

		$tip = $stated ? $answer->getTip() : null;
		if ($tip !== null) {
			$this->tips[$tip] = $tip;
		}

		return true;
	}

	/**
	 * Whether the open answer rests on evidence of a subclass: a scanned one declaring it, or a counted test double.
	 */
	private static function subclassed(FinalityAnswer $answer): bool
	{
		return in_array(
			$answer->getReason(),
			[FinalityAnswer::EXTENDED, FinalityAnswer::DOUBLED, FinalityAnswer::UNKNOWN_DOUBLES],
			true,
		);
	}

	/**
	 * @return list<array{string, string}>
	 */
	public function getValueDependencies(): array
	{
		return array_values($this->valueDependencies);
	}

	/**
	 * @return list<string>
	 */
	public function getTips(): array
	{
		return array_values($this->tips);
	}

}
