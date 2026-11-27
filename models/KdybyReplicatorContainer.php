<?php declare(strict_types = 1);

// The models of Kdyby\Replicator\Container (kdyby/forms-replicator 2.0 and 3.0) the trace runs in place of its bodies
// (BodyModels). Parsed, never loaded. Pinned against the package by KdybyReplicatorBodyModelTest.

namespace OriPhpstan\Nette\Models;

final class KdybyReplicatorContainer
{

	// A row of the next free index; the rows the factory builds are the same row joined, so the index is any.
	public function createOne(?string $name = null): \Nette\Forms\Container
	{
		if ($name === null) {
			$name = \OriPhpstan\Nette\Tracing\Model\anyName();
		}

		return $this[$name];
	}

	// The rows the default count asks for, or while forced on a submitted form one more as long as fewer exist.
	protected function createDefault(): void
	{
		if (!$this->createDefault) {
			return;
		}

		if (!$this->getForm()->isSubmitted()) {
			foreach (\range(0, $this->createDefault - 1) as $key) {
				$this->createOne((string) $key);
			}
		} elseif ($this->forceDefault) {
			while (\OriPhpstan\Nette\Tracing\Model\maybe()) {
				$this->createOne();
			}
		}
	}

	/**
	 * @return iterable<\Nette\Forms\Container>
	 */
	public function getContainers(bool $recursive = false): iterable
	{
		return $this->getComponents($recursive, \Nette\Forms\Container::class);
	}

}
