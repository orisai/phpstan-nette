<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\ValueId;
use PhpParser\Node\Expr\CallLike;
use function array_keys;
use function count;
use function implode;
use function sha1;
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

	/** @var array<string, true> */
	private array $standIns = [];

	/** @var array<string, string> */
	private array $unnamed = [];

	/** @var array<string, true> */
	private array $unfollowed = [];

	/** @var array<string, non-empty-list<string>> */
	private array $oneOf = [];

	private bool $standingIn = false;

	public function add(string $container, string $name, Frame $frame, CallLike $call): void
	{
		$this->adds[$container][$name][$frame->activation() . "\0" . spl_object_id($call)] = [$frame, $call];
	}

	public function created(string $container, Frame $frame): void
	{
		$this->creators[$container] ??= $frame;
	}

	/** Has the lazy reads of a container no trace saw created hold a stand-in for what its subclass creates as well. */
	public function standIn(): void
	{
		$this->standingIn = true;
	}

	/** Whether the object may be one of a subclass: neither the traced one nor one a trace saw created. */
	public function standsInFor(string $container): bool
	{
		return $this->standingIn && $this->mayBeOfSubclass($container);
	}

	public function mayBeOfSubclass(string $container): bool
	{
		return ValueId::isAllocation($container) && !isset($this->creators[$container]);
	}

	public function stoodIn(string $container): void
	{
		$this->standIns[$container] = true;
	}

	/** Whether the container is a stand-in, which holds what the trace adds outside the factory alone. */
	public function isStandIn(string $container): bool
	{
		return isset($this->standIns[$container]);
	}

	/** Whether a read of a child of a container the tree does not follow is kept, for what the code adds to the child. */
	public function followsUnknown(): bool
	{
		return $this->standingIn;
	}

	/**
	 * One object for the children of several containers a read may give, which only what is added to it tells apart.
	 *
	 * @param non-empty-list<string> $children by their childId()
	 */
	public function oneOfUnfollowed(array $children): string
	{
		if (count($children) === 1) {
			return $children[0];
		}

		$id = ComponentTree::childId('one of ' . sha1(implode("\0", $children)), null) ?? $children[0];
		$this->oneOf[$id] = $children;

		return $id;
	}

	public function addToUnfollowed(string $child): void
	{
		foreach ($this->oneOf[$child] ?? [$child] as $one) {
			$this->unfollowed[$one] = true;
		}
	}

	/**
	 * @return list<string> the children of containers the tree does not follow the code adds to, by their childId()
	 */
	public function unfollowed(): array
	{
		return array_keys($this->unfollowed);
	}

	/** Has a read of a child under a name the trace does not know give the object, where the tree follows it. */
	public function standsForUnnamed(string $container, string $child): void
	{
		$this->unnamed[$container] = $child;
	}

	public function unnamedOf(string $container): ?string
	{
		return $this->unnamed[$container] ?? null;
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
