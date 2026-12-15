<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\DeadCode;

use OriPhpstan\Nette\Latte\DeadCode\TemplateVariableReads;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sort;

final class TemplateVariableReadsTest extends TestCase
{

	use VersionGroupGate;

	/** A write target, a variable named by an expression, get_defined_vars() and extract() read no name. */
	public function testOnlyVariablesReadByNameCount(): void
	{
		$code = <<<'PHP'
<?php
function latteMain($param, $ʟ_args) {
	$written = 1;
	[$listed, [$nested]] = [1, [2]];
	foreach ($items as $key => $value) {
		echo $value;
	}
	static $kept;
	try {
	} catch (Exception $caught) {
	}
	$counter .= 'x';
	$holder->field = 1;
	echo $read, $this->x, $ʟ_tmp, $$dynamic, ${'literal'};
	extract($ʟ_args);
	get_defined_vars();
	$closure = function () use ($captured) {
	};
	isset($checked);
}
PHP;
		$names = TemplateVariableReads::of((new ParserFactory())->createForHostVersion()->parse($code) ?? []);
		sort($names);

		self::assertSame(['captured', 'checked', 'counter', 'dynamic', 'holder', 'items', 'read', 'value'], $names);
	}

}
