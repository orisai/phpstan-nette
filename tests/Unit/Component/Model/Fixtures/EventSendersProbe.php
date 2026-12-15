<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures;

use Nette\SmartObject;
use Nette\Utils\Arrays;
use function count;

/**
 * @method void onFirst(self $sender, int $value)
 */
final class EventSendersProbe
{

	use SmartObject;
	use EventSendersProbeFiring;

	/** @var list<callable> */
	public array $onFirst = [];

	/** @var list<callable> */
	public array $onSecond = [];

	/** @var list<callable> */
	public array $onDiffering = [];

	/** @var list<callable> */
	public array $onIterated = [];

	/** @var list<callable> */
	public array $onTraited = [];

	/** @var list<callable> */
	public array $onNever = [];

	/** @var list<callable> */
	public static array $onStatic = [];

	/** @var list<callable> */
	protected array $onProtected = [];

	/** @var list<callable> */
	public array $onSpread = [];

	public function fire(int $value): void
	{
		$this->onFirst($this, $value);
		if (count($this->onFirst) > 0) {
			Arrays::invoke($this->onFirst, $this, $value);
		}

		Arrays::invoke($this->onSecond, $value, $this);
		$this->onDiffering($this);
		$this->onDiffering($value);
		foreach ($this->onIterated as $handler) {
			$handler($this);
		}

		$this->onSpread(...[$this]);
	}

}
