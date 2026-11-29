<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Debug;

use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\VerbosityLevel;
use ReflectionNamedType;
use function array_intersect_key;
use function array_slice;
use function assert;
use function count;
use function implode;
use function in_array;
use function ksort;
use function sort;
use function sprintf;
use function strpos;
use const PHP_INT_MAX;

// What dumpTrace() reports: the body holding the call traced again with a recording attached (TraceRecording), only for
// the dump, its result kept nowhere - the objects the argument holds where the call is, where each came from, what
// happened to them on the paths reaching the call, and where the trace lost sight of them.
/**
 * @internal
 */
final class TraceDump
{

	public const MAX_LINES = 20;

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	/** @var list<TraceLabeller> */
	private array $labellers;

	private int $recordings = 0;

	private int $recorderCalls = 0;

	/**
	 * @param list<string> $firstPartyPaths
	 * @param list<TraceLabeller> $labellers
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		array $firstPartyPaths,
		array $labellers
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->labellers = $labellers;
	}

	// How many traces the dumps of this process recorded, and how many times their composers told a recording anything.
	public function getRecordings(): int
	{
		return $this->recordings;
	}

	public function getRecorderCalls(): int
	{
		return $this->recorderCalls;
	}

	public function dump(FuncCall $call, Scope $scope): string
	{
		$arg = $call->getArgs()[0]->value;
		$described = 'dumpTrace(' . (new ShortNamePrinter())->prettyPrintExpr($arg) . ')';
		$targets = $scope->getType($arg)->getObjectClassNames();
		if ($targets === []) {
			return $described . ': not an object the trace follows ('
				. $scope->getType($arg)->describe(VerbosityLevel::typeOnly()) . ')';
		}

		$file = $scope->getFile();
		$entryClass = $scope->isInClass()
			? $scope->getClassReflection()
			: Composer::freeClass($this->reflectionProvider);
		$recording = new TraceRecording(
			$this->reflectionProvider,
			$this->boundary,
			$this->summaries,
			$targets,
			$entryClass->getName(),
			$file,
			$call->getStartFilePos(),
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			new CallResolver(),
			$this->boundary,
			$recording,
			$entryClass,
		);
		$composer->observe($recording);
		$composer->record($recording);
		$this->recordings++;
		$states = [new PathState([], new TraceHistory())];
		$traced = $this->run($composer, $recording, $scope, $states);
		$this->recorderCalls += $recording->getCalls();
		if (!$traced) {
			return $described . ': the trace cannot read the body holding the call';
		}

		return $described . ":\n" . $this->render($recording);
	}

	/**
	 * @param list<PathState> $states
	 */
	private function run(Composer $composer, TraceRecording $recording, Scope $scope, array $states): bool
	{
		$file = $scope->getFile();
		$function = $scope->getFunction();
		if ($function instanceof MethodReflection && $scope->isInClass()) {
			$native = $scope->getClassReflection()->getNativeReflection();
			if (!$native->hasMethod($function->getName())) {
				return false;
			}

			$method = $native->getMethod($function->getName());
			$parameters = [];
			foreach ($method->getParameters() as $position => $parameter) {
				$type = $parameter->getType();
				if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
					$parameters[$position] = $recording->parameter(
						$position,
						$parameter->getName(),
						$type->getName(),
						$method->getDeclaringClass()->getName() . '::' . $method->getName() . '()',
					);
				}
			}

			return $composer->invokeBound($method, $parameters, $states) !== null;
		}

		if ($function !== null) {
			$node = $this->summaries->functionNode($file, $function->getName());
			if ($node === null) {
				return false;
			}

			$composer->invokeFunction($function->getName(), $file, $node, $states);

			return true;
		}

		$node = $this->summaries->scriptNode($file);
		if (!$node instanceof Function_) {
			return false;
		}

		$composer->invokeScript($node, $file, 'script', $states);

		return true;
	}

	private function render(TraceRecording $recording): string
	{
		$dumps = $recording->getDumps();
		if ($dumps === []) {
			return 'no path of the trace reaches the call';
		}

		$ids = [];
		$history = null;
		$everywhere = null;
		foreach ($dumps as [$held, $reached]) {
			$ids += $held;
			$joined = $history === null ? $reached : $history->joinedWith($reached, '');
			assert($joined instanceof TraceHistory);
			$history = $joined;
			$everywhere = $everywhere === null ? $held : array_intersect_key($everywhere, $held);
		}

		$origins = [];
		$followed = [];
		$unknown = isset($ids[ValueId::UNKNOWN]);
		foreach ($ids as $id => $_) {
			$origin = $recording->originOf($id);
			if ($origin === null) {
				continue;
			}

			$followed[$id] = true;
			$origins[] = $origin . (isset($everywhere[$id]) ? '' : ' (only on some paths)');
		}

		sort($origins);
		if ($origins === []) {
			$origins[] = 'unknown origin: the trace holds no object it follows for the value here';
		} elseif ($unknown) {
			$origins[] = 'or an object of unknown origin';
		}

		$lines = ['Origin: ' . implode('; ', $origins)];
		$events = [];
		$losses = [];
		foreach ($recording->getEvents() as $key => $event) {
			if (array_intersect_key($event['ids'], $followed) === []) {
				continue;
			}

			$certain = $history->getEvents()[$key] ?? null;
			if ($certain === null) {
				continue;
			}

			$line = $event['where'] . ': ' . $event['text'];
			if ($event['call'] !== null) {
				$line .= $this->labelled($recording, $event['call']);
			}

			$line .= '; ' . self::certainty($certain, $event['context'])
				. ($event['frame'] === '' ? '' : ' (in ' . $event['frame'] . ')');
			if (strpos($key, 'loss') === 0) {
				$losses[$event['seq']] = $line;
			} else {
				$events[$event['seq']] = $line;
			}
		}

		$spent = $recording->getSpent();
		if ($spent !== null) {
			$losses[PHP_INT_MAX] = 'the trace spent its budget (' . $spent . '): no call past it was followed';
		}

		ksort($events);
		ksort($losses);
		$lines[] = 'Events:' . ($events === [] ? ' none' : '');
		foreach (self::bounded($events) as $line) {
			$lines[] = '  ' . $line;
		}

		$lines[] = 'Knowledge lost:' . ($losses === [] ? ' nowhere' : '');
		foreach (self::bounded($losses) as $line) {
			$lines[] = '  ' . $line;
		}

		return implode("\n", $lines);
	}

	private function labelled(TraceRecording $recording, CallLike $call): string
	{
		$target = $recording->targetOf($call);
		$labels = [];
		foreach ($this->labellers as $labeller) {
			$label = $labeller->label($call, $target);
			if ($label !== null && !in_array($label, $labels, true)) {
				$labels[] = $label;
			}
		}

		$resolutions = $recording->resolutionsOf($call);

		return ($labels === [] ? '' : ' [' . implode('; ', $labels) . ']')
			. ' -> ' . ($resolutions === []
				? ($call instanceof FuncCall && !$call->name instanceof Name
					? 'runs the callables the trace knows the value to be'
					: 'runs no body the trace reads')
				: implode('; ', $resolutions));
	}

	/**
	 * @param list<string> $context
	 */
	private static function certainty(bool $certain, array $context): string
	{
		if ($certain) {
			return 'on every path' . ($context === [] ? '' : ' (' . implode(', ', $context) . ')');
		}

		if ($context === []) {
			return 'only on some paths';
		}

		$loop = false;
		foreach ($context as $label) {
			$loop = $loop || strpos($label, 'in a loop') === 0;
		}

		return 'only ' . implode(', ', $context) . ($loop ? ', zero or more times' : '');
	}

	/**
	 * @param array<int, string> $lines
	 * @return list<string>
	 */
	private static function bounded(array $lines): array
	{
		$kept = [];
		foreach (array_slice($lines, 0, self::MAX_LINES) as $line) {
			$kept[] = $line;
		}

		if (count($lines) > self::MAX_LINES) {
			$kept[] = sprintf('… %d more', count($lines) - self::MAX_LINES);
		}

		return $kept;
	}

}
