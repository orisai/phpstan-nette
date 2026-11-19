<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use Closure;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\AttributeReflection;
use ReflectionClass;
use ReflectionMethod;
use function array_merge;
use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;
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

	public const PHASE_CONSTRUCT = 'construct';

	public const PHASE_INJECT = 'inject';

	public const PHASE_CHECK_REQUIREMENTS = 'checkRequirements';

	public const PHASE_STARTUP = 'startup';

	public const PHASE_ACTION = 'action';

	public const PHASE_SIGNAL = 'signal';

	public const PHASE_BEFORE_RENDER = 'beforeRender';

	public const PHASE_RENDER = 'render';

	public const PHASE_AFTER_RENDER = 'afterRender';

	public const PHASE_SHUTDOWN = 'shutdown';

	// A method called from outside the class, at a time nothing proves.
	public const PHASE_EXTERNAL = 'external';

	// The action of a presenter no action or render method and no template names: run() runs its lifecycle for any
	// action requested, which renders only what a step of it sets.
	public const UNKNOWN_ACTION = "\0action";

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
			// run() sets the action and the view of the request after the presenter is created and injected.
			$live = self::requested($live, $action);
			$live = self::phase(
				self::requiredActions($composer->getEntryClass()->getAttributes(), true, $live),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			foreach ([self::PHASE_CHECK_REQUIREMENTS => 'checkRequirements', self::PHASE_STARTUP => 'startup'] as $phase => $hook) {
				$entering = self::inPhase($live, $phase);
				if ($phase === self::PHASE_STARTUP) {
					$entering = self::fired($composer, 'onStartup', $entering);
				}

				$live = self::phase(
					$composer->invokeNamed($hook, $entering),
					$sent,
					$shutdown,
					$final,
					$failed,
				);
			}

			$live = self::dispatch(
				$composer,
				'action',
				NetteModel::VAR_ACTION,
				self::inPhase($live, self::PHASE_ACTION),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			$live = self::phase(
				self::signal($signals, self::inPhase($live, self::PHASE_SIGNAL)),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			$live = self::phase(
				$composer->invokeNamed('beforeRender', self::inPhase($live, self::PHASE_BEFORE_RENDER)),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			$live = self::fired($composer, 'onRender', $live);
			$live = self::dispatch(
				$composer,
				'render',
				NetteModel::VAR_VIEW,
				self::inPhase($live, self::PHASE_RENDER),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			$live = self::phase(
				$composer->invokeNamed('afterRender', self::inPhase($live, self::PHASE_AFTER_RENDER)),
				$sent,
				$shutdown,
				$final,
				$failed,
			);
			foreach ($live as $done) {
				$sent[] = $done;
			}

			$sent = self::completed($composer, $sent, $shutdown, $final, $failed);
			$toShutdown = $shutdown;
			foreach ($sent as $sentState) {
				$toShutdown[] = $sentState->withVar(
					NetteModel::VAR_SENT,
					$sentState->getVar(NetteModel::VAR_VIEW) ?? '',
				);
			}

			$after = $composer->invokeNamed(
				'shutdown',
				self::fired($composer, 'onShutdown', self::inPhase($toShutdown, self::PHASE_SHUTDOWN)),
			);
			foreach ($after->buckets() as $bucket) {
				foreach ($after->states($bucket) as $end) {
					$final[] = $end->getVar(NetteModel::VAR_SENT) !== null ? $sendTemplate($end) : $end;
				}
			}
		}

		return $final;
	}

	// Presenter::run() fires onStartup before startup(), onRender after beforeRender() and onShutdown before shutdown(),
	// with the presenter (and the response for onShutdown, which the trace does not know).

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private static function fired(Composer $composer, string $event, array $states): array
	{
		$arguments = [new Variable('this')];
		if ($event === 'onShutdown') {
			$arguments[] = new ConstFetch(new Name('null'));
		}

		return $composer->fireEvent($event, $arguments, $states)->states(Flow::NEXT);
	}

	// nette/application 3.3: sendTemplate() hands the template to completeTemplate() before it sends it, so a first-party
	// override runs on every path sending the presenter's own template, with that template.

	/**
	 * @param list<PathState> $sent
	 * @param list<PathState> $shutdown
	 * @param list<PathState> $final
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function completed(
		Composer $composer,
		array $sent,
		array &$shutdown,
		array &$final,
		array &$failed
	): array
	{
		$native = $composer->getEntryClass()->getNativeReflection();
		if (
			$sent === []
			|| !(new ReflectionClass(Presenter::class))->hasMethod('completeTemplate')
			|| !$native->hasMethod('completeTemplate')
		) {
			return $sent;
		}

		$method = $native->getMethod('completeTemplate');
		if ($method->getDeclaringClass()->getName() === Presenter::class) {
			return $sent;
		}

		$template = new MethodCall(new Variable('this'), new Identifier('getTemplate'));
		$completed = [];
		$next = self::phase($composer->invokeWith($method, [$template], $sent), $completed, $shutdown, $final, $failed);

		return array_merge($next, $completed);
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
			$flow = self::signal($signals, self::inPhase($live, self::PHASE_SIGNAL));
			self::collect($flow, $final, $failed);
			$flow = $composer->invokeNamed($method, self::inPhase($flow->states(Flow::NEXT), self::PHASE_RENDER));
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
		$states = self::inPhase($states, self::PHASE_INJECT);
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
	// returning from the method, and those leaving by a throw or an exit, are also handed back on their own.

	/**
	 * @param list<PathState> $returned
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	public static function external(
		Composer $composer,
		PathState $initial,
		ReflectionMethod $method,
		array &$returned,
		string $phase = self::PHASE_EXTERNAL,
		array &$failed = []
	): array
	{
		$final = [];
		$live = self::constructed(
			$composer,
			[$initial->withVar(NetteModel::VAR_ENTRY, $method->getName())],
			[],
			$final,
			$failed,
		);
		$flow = $composer->invoke($method, self::inPhase($live, $phase));
		self::collect($flow, $final, $failed);
		$returned = $flow->states(Flow::NEXT);
		foreach ($returned as $end) {
			$final[] = $end;
		}

		return $final;
	}

	// The step a presenter's own method runs in when nette/application calls it, the external one for any other.
	public static function presenterPhaseOf(string $method): string
	{
		$phase = [
			'__construct' => self::PHASE_CONSTRUCT,
			'checkrequirements' => self::PHASE_CHECK_REQUIREMENTS,
			'startup' => self::PHASE_STARTUP,
			'beforerender' => self::PHASE_BEFORE_RENDER,
			'afterrender' => self::PHASE_AFTER_RENDER,
			'shutdown' => self::PHASE_SHUTDOWN,
		][strtolower($method)] ?? null;
		if ($phase !== null) {
			return $phase;
		}

		$prefixes = [
			'inject' => self::PHASE_INJECT,
			'action' => self::PHASE_ACTION,
			'render' => self::PHASE_RENDER,
			'handle' => self::PHASE_SIGNAL,
		];
		foreach ($prefixes as $prefix => $step) {
			if (
				strncmp($method, $prefix, strlen($prefix)) === 0
				&& preg_match('~^[A-Z0-9]~', substr($method, strlen($prefix))) === 1
			) {
				return $step;
			}
		}

		return self::PHASE_EXTERNAL;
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
		$flow = $composer->invokeNamed('__construct', self::inPhase($states, self::PHASE_CONSTRUCT));
		self::collect($flow, $final, $failed);
		$live = self::inPhase($flow->states(Flow::NEXT), self::PHASE_INJECT);
		foreach ($injects as $inject) {
			$flow = $composer->invoke($inject, $live);
			self::collect($flow, $final, $failed);
			$live = $flow->states(Flow::NEXT);
		}

		return $live;
	}

	// Component::tryCall(): a public, non-static, non-abstract method of that name runs after checkRequirements() is
	// given its reflection, as it is for an action, a render and a signal method.

	/**
	 * @param list<PathState> $states
	 */
	public static function tryCall(Composer $composer, string $name, array $states): Flow
	{
		$native = $composer->getEntryClass()->getNativeReflection();
		if (!$native->hasMethod($name)) {
			return Flow::of($states);
		}

		$method = $native->getMethod($name);
		if (!$method->isPublic() || $method->isStatic() || $method->isAbstract()) {
			return Flow::of($states);
		}

		$entry = $composer->getEntryClass();
		$required = self::requiredActions(
			$entry->getNativeMethod($name)->getAttributes(),
			$entry->is(Presenter::class),
			$states,
		);
		$flow = $composer->invokeNamed('checkRequirements', $required->states(Flow::NEXT));
		$required->take(Flow::NEXT);
		$called = $composer->invoke($method, $flow->states(Flow::NEXT));
		$flow->take(Flow::NEXT);
		$called->absorb($flow, '');
		$called->absorb($required, '');

		return $called;
	}

	// AccessPolicy (nette/application 3.2+) checks the #[Requires] of the presenter class before checkRequirements(),
	// and of each action, render and signal method before it runs: a request whose action is not listed in `actions`
	// fails with error(), and `actions` on a method of a class other than a presenter throws. The other arguments
	// depend on the request, which may pass them.

	/**
	 * @param list<AttributeReflection> $attributes
	 * @param list<PathState> $states
	 */
	private static function requiredActions(array $attributes, bool $presenter, array $states): Flow
	{
		$lists = [];
		foreach ($attributes as $attribute) {
			if ($attribute->getName() !== Requires::class) {
				continue;
			}

			$actions = $attribute->getArgumentTypes()['actions'] ?? null;
			if ($actions === null || $actions->isNull()->yes()) {
				continue;
			}

			$list = $actions->isArray()->yes();
			$names = [];
			foreach (($list ? $actions->getIterableValueType() : $actions)->getConstantStrings() as $string) {
				$names[] = $string->getValue();
			}

			$constant = $list ? $actions->isConstantArray()->yes() : $actions->isConstantValue()->yes();
			$lists[] = $names !== [] && $constant ? $names : null;
		}

		$flow = Flow::of([]);
		foreach ($states as $state) {
			$action = $state->getVar(NetteModel::VAR_ACTION);
			$allowed = true;
			foreach ($lists as $names) {
				if ($names === null || !is_string($action) || $action === self::UNKNOWN_ACTION) {
					continue;
				}

				$allowed = $allowed && $presenter && in_array($action, $names, true);
			}

			$flow->add($allowed ? Flow::NEXT : Flow::THROW, $state, 'its action is not allowed by #[Requires]');
		}

		return $flow;
	}

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private static function inPhase(array $states, string $phase): array
	{
		$entered = [];
		foreach ($states as $state) {
			$entered[] = $state->withVar(NetteModel::VAR_PHASE, $phase);
		}

		return $entered;
	}

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private static function requested(array $states, string $action): array
	{
		$requested = [];
		foreach ($states as $state) {
			$requested[] = $state->withVar(NetteModel::VAR_ACTION, $action)->withVar(NetteModel::VAR_VIEW, $action);
		}

		return $requested;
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
				$flow = $name === null || $name === self::UNKNOWN_ACTION
					? Flow::of([$state])
					: self::tryCall($composer, $prefix . $name, [$state]);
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
					$shutdown[] = $state->withVar(NetteModel::VAR_RESPONDED_IN, $state->getVar(NetteModel::VAR_PHASE));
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
		// switch() anywhere but in an action or render method fails the request (nette/application 3.2+).
		if ($bucket === Flow::THROW || $bucket === Flow::EXIT || $bucket === NetteModel::ABORT_SWITCH) {
			$failed[] = $state;
		}
	}

}
