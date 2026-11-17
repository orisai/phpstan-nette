<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Nette;

use Closure;
use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use ReflectionMethod;
use function array_merge;
use function implode;
use function sprintf;
use function strncmp;
use function strtolower;
use function usort;

// The entry paths of a presenter and of a control, in the order nette/application runs them.
//
// Presenter::run() (3.1, 3.2, 3.3): after the constructor and the inject methods, checkRequirements(), startup(),
// action<Action>() (3.2+: switch() re-dispatches), the signal (handle<Signal>() or a form event), beforeRender(),
// render<View>() (3.2+: switch() sets the view and re-dispatches), afterRender(), sendTemplate(); a redirect, a
// forward, another response or terminate() skips to the shutdown, error() and an uncaught exception skip
// everything. shutdown() runs before the response is sent, so a full-page render follows it. Each action is a
// path: an action exists when a template file of its view does, its methods are optional.
//
// A control renders when its parent template calls one of its render<Part>() methods; the template is rendered at
// the explicit render calls of that method, and a signal may run before it.
final class Lifecycle
{

	private const MAX_SWITCHES = 5;

	// The paths leaving by a throw or an exit are also handed back on their own.

	/**
	 * @param list<string> $actions
	 * @param list<SignalArm> $signals
	 * @param Closure(PathState): PathState $sendTemplate
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	public static function presenter(
		Composer $composer,
		PathState $initial,
		array $actions,
		array $signals,
		Closure $sendTemplate,
		array &$failed = []
	): array
	{
		$final = [];
		$injects = self::injectMethods($composer);
		foreach ($actions as $action) {
			$state = $initial
				->withVar(NetteModel::VAR_ENTRY, $action)
				->withVar(NetteModel::VAR_ACTION, $action)
				->withVar(NetteModel::VAR_VIEW, $action)
				->withVar(NetteModel::VAR_SENT, null);

			$sent = [];
			$shutdown = [];
			$live = self::constructed($composer, [$state], $injects, $final, $failed);
			foreach (['checkRequirements', 'startup'] as $hook) {
				$live = self::phase($composer->invokeNamed($hook, $live), $sent, $shutdown, $final, $failed);
			}

			$live = self::dispatch(
				$composer,
				'action',
				NetteModel::VAR_ACTION,
				$live,
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			$live = self::phase(self::signal($signals, $live), $sent, $shutdown, $final, $failed);
			$live = self::phase($composer->invokeNamed('beforeRender', $live), $sent, $shutdown, $final, $failed);
			$live = self::dispatch($composer, 'render', NetteModel::VAR_VIEW, $live, $sent, $shutdown, $final, $failed);
			$live = self::phase($composer->invokeNamed('afterRender', $live), $sent, $shutdown, $final, $failed);
			foreach ($live as $done) {
				$sent[] = $done;
			}

			$toShutdown = $shutdown;
			foreach ($sent as $sentState) {
				$toShutdown[] = $sentState->withVar(
					NetteModel::VAR_SENT,
					$sentState->getVar(NetteModel::VAR_VIEW) ?? '',
				);
			}

			$after = $composer->invokeNamed('shutdown', $toShutdown);
			foreach ($after->buckets() as $bucket) {
				foreach ($after->states($bucket) as $end) {
					$final[] = $end->getVar(NetteModel::VAR_SENT) !== null ? $sendTemplate($end) : $end;
				}
			}
		}

		return $final;
	}

	/**
	 * @param list<string> $renderMethods
	 * @param list<SignalArm> $signals
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	public static function control(
		Composer $composer,
		PathState $initial,
		array $renderMethods,
		array $signals,
		array &$failed = []
	): array
	{
		$final = [];
		$injects = self::injectMethods($composer);
		foreach ($renderMethods as $method) {
			$live = self::constructed(
				$composer,
				[$initial->withVar(NetteModel::VAR_ENTRY, $method)],
				[],
				$final,
				$failed,
			);
			$live = self::maybeInjected($composer, $live, $injects, $final, $failed);
			$flow = self::signal($signals, $live);
			self::collect($flow, $final, $failed);
			$flow = $composer->invokeNamed($method, $flow->states(Flow::NEXT));
			self::collect($flow, $final, $failed);
			foreach ($flow->states(Flow::NEXT) as $end) {
				$final[] = $end;
			}
		}

		return $final;
	}

	// The container calls a control's inject methods only when it creates the control as a service with inject
	// enabled; a control created in a createComponent<Name>() factory gets none. Which one a control is, is
	// container state the trace does not read, so they may or may not have run before the render.

	/**
	 * @param list<PathState> $states
	 * @param list<ReflectionMethod> $injects
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function maybeInjected(
		Composer $composer,
		array $states,
		array $injects,
		array &$final,
		array &$failed
	): array
	{
		if ($injects === [] || $states === []) {
			return $states;
		}

		$names = [];
		$live = $states;
		foreach ($injects as $inject) {
			$names[] = $inject->getDeclaringClass()->getName() . '::' . $inject->getName() . '()';
			$flow = $composer->invoke($inject, $live);
			self::collect($flow, $final, $failed);
			$live = $flow->states(Flow::NEXT);
		}

		$reason = sprintf(
			'in %s, which the container calls only when it creates %s as a service with inject enabled',
			implode(', ', $names),
			$composer->getEntryClass()->getName(),
		);
		$flow = Flow::of($states);
		$flow->addAll(Flow::NEXT, $live, $reason);

		return $flow->states(Flow::NEXT);
	}

	// A method called from outside the class, at a time nothing proves: it runs after the constructor only. The paths
	// returning from the method are also handed back on their own.

	/**
	 * @param list<PathState> $returned
	 * @return list<PathState>
	 */
	public static function external(
		Composer $composer,
		PathState $initial,
		ReflectionMethod $method,
		array &$returned
	): array
	{
		$final = [];
		$failed = [];
		$live = self::constructed(
			$composer,
			[$initial->withVar(NetteModel::VAR_ENTRY, $method->getName())],
			[],
			$final,
			$failed,
		);
		$flow = $composer->invoke($method, $live);
		self::collect($flow, $final, $failed);
		$returned = $flow->states(Flow::NEXT);
		foreach ($returned as $end) {
			$final[] = $end;
		}

		return $final;
	}

	// The public inject<Name>() methods, in name order: the container calls each once, in no proven order.

	/**
	 * @return list<ReflectionMethod>
	 */
	private static function injectMethods(Composer $composer): array
	{
		$methods = [];
		foreach ($composer->getEntryClass()->getNativeReflection()->getMethods() as $method) {
			if (
				$method->isPublic()
				&& !$method->isStatic()
				&& strncmp(
					strtolower($method->getName()),
					'inject',
					6,
				) === 0
			) {
				$methods[] = $method;
			}
		}

		usort($methods, static fn (ReflectionMethod $a, ReflectionMethod $b): int => $a->getName() <=> $b->getName());

		return $methods;
	}

	/**
	 * @param list<PathState> $states
	 * @param list<ReflectionMethod> $injects
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function constructed(
		Composer $composer,
		array $states,
		array $injects,
		array &$final,
		array &$failed
	): array
	{
		$flow = $composer->invokeNamed('__construct', $states);
		self::collect($flow, $final, $failed);
		$live = $flow->states(Flow::NEXT);
		foreach ($injects as $inject) {
			$flow = $composer->invoke($inject, $live);
			self::collect($flow, $final, $failed);
			$live = $flow->states(Flow::NEXT);
		}

		return $live;
	}

	/**
	 * @param list<SignalArm> $signals
	 * @param list<PathState> $states
	 */
	private static function signal(array $signals, array $states): Flow
	{
		$flow = Flow::of($states);
		foreach ($signals as $signal) {
			$arm = $signal->run($states);
			foreach ($arm->buckets() as $bucket) {
				$flow->addAll($bucket, $arm->states($bucket), $signal->getReason());
			}
		}

		return $flow;
	}

	/**
	 * @param list<PathState> $states
	 * @param list<PathState> $sent
	 * @param list<PathState> $shutdown
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function dispatch(
		Composer $composer,
		string $prefix,
		string $variable,
		array $states,
		array &$sent,
		array &$shutdown,
		array &$final,
		array &$failed
	): array
	{
		$live = [];
		$queue = $states;
		for ($hop = 0; $queue !== [] && $hop < self::MAX_SWITCHES; $hop++) {
			$next = [];
			foreach ($queue as $state) {
				$name = $state->getVar($variable);
				$flow = $name === null ? Flow::of([$state]) : $composer->invokeNamed($prefix . $name, [$state]);
				foreach ($flow->states(NetteModel::ABORT_SWITCH) as $switched) {
					$target = $switched->getVar(NetteModel::VAR_SWITCH);
					$target = $target === '' ? null : $target;
					$switched = $switched->withoutVar(NetteModel::VAR_SWITCH)->withVar(NetteModel::VAR_VIEW, $target);
					$next[] = $variable === NetteModel::VAR_ACTION
						? $switched->withVar(NetteModel::VAR_ACTION, $target)
						: $switched;
				}

				$flow->take(NetteModel::ABORT_SWITCH);
				$live = array_merge($live, self::phase($flow, $sent, $shutdown, $final, $failed));
			}

			$queue = $next;
		}

		return $live;
	}

	/**
	 * @param list<PathState> $sent
	 * @param list<PathState> $shutdown
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function phase(Flow $flow, array &$sent, array &$shutdown, array &$final, array &$failed): array
	{
		foreach ($flow->buckets() as $bucket) {
			if ($bucket === Flow::NEXT) {
				continue;
			}

			foreach ($flow->states($bucket) as $state) {
				if ($bucket === NetteModel::ABORT_TEMPLATE) {
					$sent[] = $state;
				} elseif ($bucket === NetteModel::ABORT_RESPONSE) {
					$shutdown[] = $state;
				} else {
					$final[] = $state;
					self::failed($bucket, $state, $failed);
				}
			}
		}

		return $flow->states(Flow::NEXT);
	}

	/**
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 */
	private static function collect(Flow $flow, array &$final, array &$failed): void
	{
		foreach ($flow->buckets() as $bucket) {
			if ($bucket === Flow::NEXT) {
				continue;
			}

			foreach ($flow->states($bucket) as $state) {
				$final[] = $state;
				self::failed($bucket, $state, $failed);
			}
		}
	}

	/**
	 * @param list<PathState> $failed
	 */
	private static function failed(string $bucket, PathState $state, array &$failed): void
	{
		if ($bucket === Flow::THROW || $bucket === Flow::EXIT) {
			$failed[] = $state;
		}
	}

}
