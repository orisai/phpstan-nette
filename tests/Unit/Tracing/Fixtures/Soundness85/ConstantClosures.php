<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness85;

use Closure;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Traced;

final class ConstantClosures
{

	public function defaultClosure(): void
	{
		$this->run(new Traced());
	}

	private function run(
		Traced $traced,
		Closure $callback = static function (Traced $traced): void {
			mark('inDefault', $traced);
		},
	): void
	{
		$callback($traced);
	}

}
