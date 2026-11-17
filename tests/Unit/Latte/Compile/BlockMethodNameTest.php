<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Compile;

use Latte\Engine;
use Latte\Loaders\StringLoader;
use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function strpos;

final class BlockMethodNameTest extends BaseTestCase
{

	use VersionGroupGate;

	public function testTheMethodIsTheOneLatteCompilesTheBlockTo(): void
	{
		$names = ['content', 'column-value', 'col.header', 'Row'];
		$source = '';
		foreach ($names as $name) {
			$source .= "{define $name}x{/define}\n";
		}

		$engine = new Engine();
		$engine->setLoader(new StringLoader(['t' => $source]));
		$compiled = $engine->compile('t');

		foreach ($names as $name) {
			self::assertNotFalse(strpos($compiled, 'function ' . BlockMethodName::of($name) . '('), $name);
		}
	}

}
