<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use Nette\Forms\Control;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Debug\TraceDomain;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function assert;

/** dumpTrace() of a form, a container or a control reads the trace the form shapes of a body come from. */
final class FormsTraceDomain implements TraceDomain
{

	private TracedFormShapes $shapes;

	private ReflectionProvider $reflectionProvider;

	public function __construct(TracedFormShapes $shapes, ReflectionProvider $reflectionProvider)
	{
		$this->shapes = $shapes;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getName(): string
	{
		return 'the forms trace';
	}

	public function traceForDump(array $classes, Scope $scope, DumpedTrace $trace): bool
	{
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(Container::class) || $reflection->implementsInterface(Control::class)) {
				return $this->shapes->traceForDump($scope, $trace);
			}
		}

		return false;
	}

	public function openReasons(DomainState $state): array
	{
		assert($state instanceof FormsTraceState);
		$tree = $state->getComponentTree();
		$reasons = [];
		foreach ($tree->parents() as $parent) {
			$open = $tree->openReasons($parent);
			if ($open !== []) {
				$reasons[$parent] = $open;
			}
		}

		foreach ($state->getRecords() as $id => $record) {
			if ($record->isWrittenUnknown()) {
				$reasons[$id][] = 'a value written to it is not known';
			}

			if ($record->isItemsUnknown()) {
				$reasons[$id][] = 'its items are not known';
			}
		}

		return $reasons;
	}

}
