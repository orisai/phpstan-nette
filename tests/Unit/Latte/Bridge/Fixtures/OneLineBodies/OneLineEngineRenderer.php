<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies;

use Latte\Engine;

final class OneLineEngineRenderer
{

	public function render(): string { return (new Engine())->renderToString(__DIR__ . '/own.latte', ['own' => 1]); } public function other(): void {}

}
