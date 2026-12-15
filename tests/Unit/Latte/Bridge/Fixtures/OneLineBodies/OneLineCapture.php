<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies;

final class OneLineCapture
{

	public function fill(): void { $label = 'saved'; $fill = static function () use ($label): string { return $label; }; } public function other(): void {}

}
