<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Latte\Engine;

final class PatternRenderer
{

	public function render(string $name): string
	{
		return (new Engine())->renderToString(__DIR__ . '/patterned/page-' . $name . '.latte', ['title' => 'x']);
	}

}
