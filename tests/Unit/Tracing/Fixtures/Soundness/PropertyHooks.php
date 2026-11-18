<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class PropertyHooks extends PropertyHooksBase
{

	public mixed $held = null {
		set {
			mark('set', $value);
			$this->held = $value;
		}
		get {
			mark('get');

			return $this->held;
		}
	}

	public Traced $virtual {
		get => new Traced();
	}

	public mixed $inherited = null {
		get {
			mark('childGet');

			return parent::$inherited::get();
		}
	}

	public mixed $short {
		set => $this->recorded($value);
	}

	public function __construct(
		public mixed $promoted = null {
			set {
				mark('promotedSet', $value);
				$this->promoted = $value;
			}
		},
	)
	{
	}

	public function recorded(mixed $value): mixed
	{
		mark('shortSet', $value);

		return $value;
	}

	public function write(): void
	{
		$this->held = new Traced();
	}

	public function read(): void
	{
		mark('read', $this->held);
	}

	public function virtual(): void
	{
		mark('virtual', $this->virtual);
	}

	public function parentHook(): void
	{
		$value = $this->inherited;
	}

	public function shortSet(): void
	{
		$this->short = new Traced();
	}

	public function promoted(): void
	{
		$this->promoted = new Traced();
	}

	public function onAnObject(): void
	{
		$other = new HookedHolder(new Traced());
		mark('held', $other->traced);
	}

}
