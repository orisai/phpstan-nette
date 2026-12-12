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

// Whether a late-bound call of a trace may run an override the trace does not read (TraceHooks::mayOverride()), one per
// trace. A private or final method, a final receiver: never; an abstract first-party method: always. Otherwise only where
// the class hierarchy knows a scanned subclass declaring the method or a counted test double replacing it, vendor methods
// included, in either project type (design-rulings.md, 2026-12-08); an abstract class is answered from its subclasses as
// any class. Where nothing is known of the subclasses (a class not scanned, no Finality; in an open project also no
// evidence), the code is read as written; in a closed project, where no subclass declares it, as final.
// In an open project an override is read strictly (strict()): it may leave out what the overridden body adds, never add
// a name the class itself does not.
// The question is asked for the code of the trace's entry class (a free trace's: the receiver's), so a stored answer
// is the same whichever file asks it. The value dependencies of the answers and the tips of those widened are kept.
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

	// The class an alias of the scanned code stands for (Finality::canonicalClass()): PHPStan may reflect the declaration
	// of the alias's name that never runs. The trace depends on the resolution.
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

	// Whether code the scanned set holds may implement the interface's method: a scanned class implementing it, or a
	// counted test double. Then a call of the method may run that code instead of a generated factory's.
	public function implemented(ClassReflection $interface, string $method, ?Frame $frame): bool
	{
		if ($this->finality === null) {
			return false;
		}

		$consumer = self::consumer($interface, $frame);
		$this->depend($this->finality->dependency($interface, $consumer));

		return self::subclassed($this->finality->ofMethod($interface, $method, $consumer));
	}

	// Whether an override proven by a scanned subclass may only take away what the overridden body adds (an open project,
	// design-rulings.md 2026-12-08: a parent reads only what it or its parents define), not open the values it is handed.
	public function strict(): bool
	{
		return $this->finality !== null && !$this->finality->isClosedProject();
	}

	// Whether a subclass of the receiver may override a method of nette/forms the package's own bodies call on their
	// object (FormFactories::SELF_CALLED), so that a body the forms model claims would run the override instead: where a
	// scanned subclass of a closed project declares one of those methods or a counted test double replaces them. Where
	// no class hierarchy tells (an open project, no Finality), the claim stays: the body followed instead would assume
	// the package's methods are not overridden too (mayOverride() counts a vendor method only where a subclass is known).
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

	// The class `static` names in the frame where what is read through it cannot differ in a subclass: its constant
	// (private or final constants never do) or its name; null where a scanned subclass of the closed project redeclaring
	// the constant (for the name: any scanned subclass, or a counted test double) may be the class. Where nothing is known
	// of the subclasses, the class is read as written.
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

	// A trace of an object of exactly the class whose overrides of the methods (lowercase) are judged one by one
	// (TracedComponentChildren::exactChildOf()): a call of one of them on the traced object (the core dispatches a
	// late-bound call, and a call on a value holding the traced object, on the entry class) runs the class's own.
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

	// A tip names only first-party code (owner, 2026-12-11): an answer about a member of the framework or a vendor
	// package rules the same, silently.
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

	// Whether the open answer rests on evidence of a subclass: a scanned one declaring it, or a counted test double.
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
