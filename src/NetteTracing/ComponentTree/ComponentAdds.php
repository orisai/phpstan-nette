<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Trace\Compose\Frame;
use PhpParser\Node\Expr\CallLike;
use function spl_object_id;

/**
 * The calls of a trace adding a child to a container it follows, and the bodies creating those containers.
 */
final class ComponentAdds
{

	/** @var array<string, array<int|string, array<string, array{Frame, CallLike}>>> container => child => call in its activation */
	private array $adds = [];

	/** @var array<string, Frame> */
	private array $creators = [];

	public function add(string $container, string $name, Frame $frame, CallLike $call): void
	{
		$this->adds[$container][$name][$frame->activation() . "\0" . spl_object_id($call)] = [$frame, $call];
	}

	public function created(string $container, Frame $frame): void
	{
		$this->creators[$container] ??= $frame;
	}

	/**
	 * @return Frame|null the body creating the container, null for one the trace did not see created
	 */
	public function creatorOf(string $container): ?Frame
	{
		return $this->creators[$container] ?? null;
	}

	/**
	 * @return array<string, array{Frame, CallLike}> the calls adding the child with their bodies, by a key of the trace
	 */
	public function of(string $container, string $name): array
	{
		return $this->adds[$container][$name] ?? [];
	}

}
