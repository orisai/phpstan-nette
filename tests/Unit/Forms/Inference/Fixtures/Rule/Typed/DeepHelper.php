<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use function array_map;

class DeepHelper
{

	public function dropCopy($holder): void
	{
		$copy = $holder;
		unset($copy['form']);
	}

	public function dropDeep($groups): void
	{
		foreach ($groups as $group) {
			foreach ($group as $holder) {
				unset($holder['form']);
			}
		}
	}

	public function dropMapped($holders): void
	{
		array_map(static function ($holder): void {
			unset($holder['form']);
		}, $holders);
	}

	public function forward($holder): void
	{
		$this->dropForwarded($holder);
	}

	public function dropForwarded($holder): void
	{
		unset($holder['form']);
	}

}
