<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Trace\Support\SentText;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use function array_intersect;
use function array_unique;
use function array_values;
use function in_array;

/**
 * Which parts of the `@orisai-nette-component-scope` lines the code judged since the last take() needs.
 *
 * @phpstan-type Uses array{string, string, list<string>}
 */
final class ScopeUses
{

	/** What a subclass may do without a line, so that nothing asks for it. */
	private const FREE = [Action::ADD, Action::WRITE, Action::READ, Action::HANDLE, Action::ANY];

	private ComponentScopes $scopes;

	/** @var array<string, Uses> */
	private array $uses = [];

	public function __construct(ComponentScopes $scopes)
	{
		$this->scopes = $scopes;
	}

	/**
	 * @param Actor::* $actor
	 * @param Action::*|null $action null for one the analysis does not see
	 * @param list<string|null> $path
	 */
	public function note(ClassReflection $class, string $actor, ?string $action, array $path): void
	{
		foreach ($this->scopes->writtenLinesOf($class) as $key => [$owner, $operands, $line]) {
			$this->add($key, $owner, $operands, $line->usedBy($actor, $action, $path));
		}
	}

	/**
	 * Notes that the class may do what its parent classes and interfaces allow a subclass that needs no line for it.
	 */
	public function noteSubclass(ClassReflection $class): void
	{
		foreach ($this->scopes->writtenLinesOf($class) as $key => [$owner, $operands, $line]) {
			if ($owner === $class->getName() || !in_array(Actor::SUBCLASS, $line->getActors(), true)) {
				continue;
			}

			$free = array_values(array_intersect($line->getActions(), self::FREE));
			$this->add($key, $owner, $operands, $free === [] ? [] : [Actor::SUBCLASS, ...$free]);
		}
	}

	/**
	 * Sends the uses to the end of the run.
	 *
	 * @param Scope&CollectedDataEmitter $scope
	 */
	public function emit(Scope $scope): void
	{
		foreach ($this->take() as $use) {
			$scope->emitCollectedData(ScopeUseCollector::class, SentText::encode($use));
		}
	}

	/**
	 * @return list<Uses> each the class declaring a line, its operands and the actors and actions used
	 */
	public function take(): array
	{
		$uses = array_values($this->uses);
		$this->uses = [];

		return $uses;
	}

	/**
	 * @param list<string> $parts
	 */
	private function add(string $key, string $owner, string $operands, array $parts): void
	{
		if ($parts !== []) {
			$this->uses[$key] = [$owner, $operands, array_values(
				array_unique([...($this->uses[$key][2] ?? []), ...$parts]),
			)];
		}
	}

}
