<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine;
use Nette\Application\UI\Template;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Debug\TraceDomain;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function assert;
use function sprintf;

/** dumpTrace() of a template object or an engine reads the trace the renders and their registrations come from. */
final class LatteTraceDomain implements TraceDomain
{

	private const REASONS = [
		CallableFact::OPEN_DYNAMIC_NAME => 'one is registered under a name that is not a literal',
		CallableFact::OPEN_LOADER => 'a filter loader is registered',
		CallableFact::OPEN_PARAMETERS => 'parameters are given in an array whose keys are not known',
		CallableFact::OPEN_UNREADABLE => 'a registration the trace cannot read',
		CallableFact::OPEN_INCLUDE => 'a file is included where a local holds the template',
		CallableFact::OPEN_UNREAD_CALL => 'the template is handed to code the trace does not read',
		CallableFact::OPEN_STORED => 'the template is stored where the trace does not follow it',
		CallableFact::OPEN_RENDERER_UNREAD_CALL => 'the renderer is handed to code the trace does not read',
		CallableFact::OPEN_RENDERER_STORED => 'the renderer is stored where the trace does not follow it',
		CallableFact::OPEN_REPLACED => 'the renderer\'s template is replaced by an object the trace does not follow',
		CallableFact::OPEN_UNATTRIBUTED => 'the trace cannot tell where the template was created',
		CallableFact::OPEN_UNLOADABLE_TEMPLATE_CLASS => 'the template class is not known to reflection',
	];

	private RenderFactsAssembler $walk;

	private ReflectionProvider $reflectionProvider;

	public function __construct(RenderFactsAssembler $walk, ReflectionProvider $reflectionProvider)
	{
		$this->walk = $walk;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getName(): string
	{
		return 'the Latte trace';
	}

	public function traceForDump(array $classes, Scope $scope, DumpedTrace $trace): bool
	{
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(Template::class) || $reflection->is(Engine::class)) {
				return $this->walk->traceForDump($scope, $trace);
			}
		}

		return false;
	}

	public function openReasons(DomainState $state): array
	{
		assert($state instanceof TemplateTraceState);
		$reasons = [];
		foreach ($state->getRegistries() as $identity => $registry) {
			if ($identity === TemplateTraceState::ANYWHERE) {
				continue;
			}

			foreach ($registry->getOpenings() as $opening) {
				$reasons[$identity][] = sprintf(
					'its %ss are not known: %s, in %s',
					$opening['type'],
					self::REASONS[$opening['reason']],
					$opening['method'],
				);
			}
		}

		$tree = $state->getComponentTree();
		foreach ($tree->parents() as $parent) {
			$open = $tree->openReasons($parent);
			if ($open !== []) {
				$reasons[$parent] = $open;
			}
		}

		return $reasons;
	}

}
