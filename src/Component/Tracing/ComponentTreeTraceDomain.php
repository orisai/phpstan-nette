<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Control;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Debug\TraceDomain;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function assert;

/** dumpTrace() of a component that is no form part reads the trace the component tree comes from. */
final class ComponentTreeTraceDomain implements TraceDomain
{

	private TracedComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	public function __construct(TracedComponentChildren $children, ReflectionProvider $reflectionProvider)
	{
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getName(): string
	{
		return 'the component tree trace';
	}

	public function traceForDump(array $classes, Scope $scope, DumpedTrace $trace): bool
	{
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if (
				$reflection->implementsInterface(IComponent::class)
				&& !$reflection->is(Container::class)
				&& !$reflection->implementsInterface(Control::class)
			) {
				return $this->children->traceForDump($scope, $trace);
			}
		}

		return false;
	}

	public function openReasons(DomainState $state): array
	{
		assert($state instanceof ComponentTreeState);
		$reasons = [];
		foreach ($state->parents() as $parent) {
			$open = $state->openReasons($parent);
			if ($open !== []) {
				$reasons[$parent] = $open;
			}
		}

		return $reasons;
	}

}
