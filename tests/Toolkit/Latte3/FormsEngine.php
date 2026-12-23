<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit\Latte3;

use Latte\Engine;
use Nette\Application\UI\Control;
use Nette\Bridges\FormsLatte\FormsExtension;

final class FormsEngine
{

	public static function create(?Control $control): Engine
	{
		$engine = (new UiLatteFactory())->create($control);
		$engine->addExtension(new FormsExtension());

		return $engine;
	}

}
