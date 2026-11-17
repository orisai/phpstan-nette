<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures;

use Nette\SmartObject;

/**
 * @method void onChange(string $value)
 */
final class EventsReplica
{

	use SmartObject;

	/** @var list<callable(string): void> */
	public array $onChange = [];

	/** @var list<callable(): void> */
	public array $on_snake = [];

	/** @var list<string> */
	public array $seen = [];

	public function __construct()
	{
		$this->onChange[] = function (string $value): void {
			$this->seen[] = 'own:' . $value;
		};
	}

}
