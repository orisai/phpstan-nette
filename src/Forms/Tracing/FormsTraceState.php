<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeHolder;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use function assert;

/**
 * The forms domain on one path: the component tree (children, presence, identity) and, by the tree's identities, the
 * record of each control and container a modelled call changed. A record is kept by the paths that hold its object;
 * a path that does not hold it says nothing of it, so a join keeps the one record there is.
 */
final class FormsTraceState implements ComponentTreeHolder
{

	private ComponentTreeState $tree;

	/** @var array<string, FieldRecord> */
	private array $records;

	/**
	 * @param array<string, FieldRecord> $records
	 */
	public function __construct(ComponentTreeState $tree, array $records = [])
	{
		$this->tree = $tree;
		$this->records = $records;
	}

	public function getComponentTree(): ComponentTreeState
	{
		return $this->tree;
	}

	public function withComponentTree(ComponentTreeState $tree): self
	{
		return $tree === $this->tree ? $this : new self($tree, $this->records);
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

		return new self($this->tree, $records);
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
			$records[$id] = isset($records[$id]) ? $records[$id]->joinedWith($record) : $record;
		}

		return new self($tree, $records);
	}

}
