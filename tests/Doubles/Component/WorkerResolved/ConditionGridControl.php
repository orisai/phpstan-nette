<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;
use function func_get_args;
use function is_numeric;

abstract class ConditionGridControl extends Control
{

	public function handleFilter(VendorSheet $sheet): void
	{
		$sheet->each(static function (array $filters) use ($sheet): void {
			foreach ($filters as $cb) {
				$sheet->each(function () use ($cb): void {
					$args = func_get_args();
					if (is_numeric($args[1] ?? null)) {
						$args[1] = (int) $args[1];
					}

					$cb(...$args);
				});
			}
		});
	}

}
