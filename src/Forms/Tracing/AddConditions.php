<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentAdds;
use OriPhpstan\Trace\Compose\Frame;
use PhpParser\Node\Expr\CallLike;
use function array_values;
use function implode;
use function ksort;
use const SORT_STRING;

/**
 * Where the containers of a trace come from: the methods creating them and adding their children, and the conditions
 * around those adds.
 */
final class AddConditions
{

	private ComponentAdds $adds;

	/** @var array<string, array{string, list<string>}> */
	private array $read = [];

	public function __construct(ComponentAdds $adds)
	{
		$this->adds = $adds;
	}

	/**
	 * @param list<string> $names the children the container holds on some paths only
	 */
	public function originOf(string $container, array $names): ShapeOrigin
	{
		$creator = $this->adds->creatorOf($container);
		$adds = [];
		foreach ($names as $name) {
			$added = $this->addsOf($container, $name, $creator);
			if ($added !== []) {
				$adds[$name] = $added;
			}
		}

		return new ShapeOrigin($creator === null ? [] : [$creator->label()], $adds);
	}

	/**
	 * @return list<array{string, list<string>}> each method adding the child, with the terms of the condition around the add, none where no condition of `$this` decides it
	 */
	private function addsOf(string $container, string $name, ?Frame $creator): array
	{
		$adds = [];
		foreach ($this->adds->of($container, $name) as $key => [$frame, $call]) {
			$add = $this->read[$container . "\0" . $key] ??= self::conditionOf($creator, $frame, $call);
			$adds[$add[0] . "\0" . implode("\0", $add[1])] = $add;
		}

		ksort($adds, SORT_STRING);

		return array_values($adds);
	}

	/**
	 * The innermost body with a condition around the add, up to the one creating the container.
	 *
	 * @return array{string, list<string>}
	 */
	private static function conditionOf(?Frame $creator, Frame $frame, CallLike $call): array
	{
		$at = $frame;
		$added = $call;
		while (true) {
			$terms = EnclosingConditions::of($at->getNode(), $added);
			if ($terms !== null && $terms !== []) {
				return [$at->label(), $terms];
			}

			$caller = $at->getCaller();
			$entering = $at->getCall();
			if (
				$terms === null
				|| $creator === null
				|| $caller === null
				|| $entering === null
				|| $at->activation() === $creator->activation()
			) {
				return [$frame->label(), []];
			}

			$at = $caller;
			$added = $entering;
		}
	}

}
