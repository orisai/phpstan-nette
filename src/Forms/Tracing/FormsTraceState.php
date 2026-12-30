<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeHolder;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Compose\ConvergingState;
use OriPhpstan\Trace\Compose\DomainState;
use function array_diff_key;
use function assert;

/**
 * The forms domain on one path: the component tree and, by its identities, the record of each control and container
 * a modelled call changed; a path holding the object without a record joins an empty one.
 */
final class FormsTraceState implements ConvergingState, ComponentTreeHolder
{

	private ComponentTreeState $tree;

	/** @var array<string, FieldRecord> */
	private array $records;

	/** @var array<string, array<string, true>> */
	private array $removals;

	/**
	 * @param array<string, FieldRecord> $records
	 * @param array<string, array<string, true>> $removals the names the code may have removed from a row of a
	 *   replicator, or from a container below it, by its identity
	 */
	public function __construct(ComponentTreeState $tree, array $records = [], array $removals = [])
	{
		$this->tree = $tree;
		$this->records = $records;
		$this->removals = $removals;
	}

	public function getComponentTree(): ComponentTreeState
	{
		return $this->tree;
	}

	public function withComponentTree(ComponentTreeState $tree): self
	{
		return $tree === $this->tree ? $this : new self($tree, $this->records, $this->removals);
	}

	public function record(string $id): ?FieldRecord
	{
		return $this->records[$id] ?? null;
	}

	/**
	 * @return array<string, FieldRecord>
	 */
	public function getRecords(): array
	{
		return $this->records;
	}

	public function withRecord(string $id, FieldRecord $record): self
	{
		$records = $this->records;
		$records[$id] = $record;

		return new self($this->tree, $records, $this->removals);
	}

	public function withRemoval(string $id, string $name): self
	{
		if (isset($this->removals[$id][$name])) {
			return $this;
		}

		$removals = $this->removals;
		$removals[$id][$name] = true;

		return new self($this->tree, $this->records, $removals);
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	public function getRemovals(): array
	{
		return $this->removals;
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		if ($other === $this) {
			return $this;
		}

		$tree = $this->tree->joinedWith($other->tree, $reason);
		assert($tree instanceof ComponentTreeState);
		$records = $this->records;
		foreach ($other->records as $id => $record) {
			$records[$id] = isset($records[$id])
				? $records[$id]->joinedWith($record)
				: ($this->tree->tracks($id) ? $record->joinedWith(new FieldRecord()) : $record);
		}

		foreach ($this->records as $id => $record) {
			if (!isset($other->records[$id]) && $other->tree->tracks($id)) {
				$records[$id] = $record->joinedWith(new FieldRecord());
			}
		}

		$removals = $this->removals;
		foreach ($other->removals as $id => $names) {
			$removals[$id] = ($removals[$id] ?? []) + $names;
		}

		return new self($tree, $records, $removals);
	}

	public function covers(DomainState $other): bool
	{
		assert($other instanceof self);
		if ($other === $this) {
			return true;
		}

		if (!$this->tree->covers($other->tree)) {
			return false;
		}

		foreach ($other->removals as $id => $names) {
			if (array_diff_key($names, $this->removals[$id] ?? []) !== []) {
				return false;
			}
		}

		foreach ($other->records as $id => $record) {
			if (!isset($this->records[$id]) || !$this->records[$id]->covers($record)) {
				return false;
			}
		}

		foreach ($this->records as $id => $record) {
			if (
				!isset($other->records[$id])
				&& $other->tree->tracks($id)
				&& !$record->covers($record->joinedWith(new FieldRecord()))
			) {
				return false;
			}
		}

		return true;
	}

}
