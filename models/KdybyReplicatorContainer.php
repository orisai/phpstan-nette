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

	// Attached to a form, or to a presenter where the form is an application form, the rows the submitted data names,
	// then the default ones.
	protected function attached(\Nette\ComponentModel\IComponent $obj): void
	{
		if (!$obj instanceof \Nette\Application\UI\Presenter && $this->getForm() instanceof \Nette\Application\UI\Form) {
			return;
		}

		$this->loadHttpData();
		$this->createDefault();
	}

	// On a submitted form a row of each name the submitted data holds an array under and no child has: names the
	// analysis does not know.
	protected function loadHttpData(): void
	{
		if (!$this->getForm()->isSubmitted()) {
			return;
		}

		while (\OriPhpstan\Nette\Tracing\Model\maybe()) {
			$this->createOne(\OriPhpstan\Nette\Tracing\Model\anyName());
		}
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
