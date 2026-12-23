<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit\Latte2;

use Latte\Engine;
use Nette\Bridges\FormsLatte\FormMacros;

final class FormsEngine
{

	public static function create(): Engine
	{
		$engine = new Engine();
		$engine->onCompile[] = static function (Engine $engine): void {
			FormMacros::install($engine->getCompiler());
		};

		return $engine;
	}

}
