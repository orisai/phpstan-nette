<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\TemplateClassProperties;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Throwable;

final class TemplateClassPropertiesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAMethodReturnIsReadOnlyForAKnownMethodCalledAsDeclared(): void
	{
		$properties = new TemplateClassProperties(self::getContainer());

		self::assertNull(
			TemplateClassProperties::withoutContainer()->methodReturn(Throwable::class, 'getMessage', false),
		);
		self::assertNull($properties->methodReturn('Scratch\\Absent', 'getMessage', false));
		self::assertNull($properties->methodReturn(Throwable::class, 'absent', false));
		self::assertNull($properties->methodReturn(Throwable::class, 'getMessage', true));
		self::assertSame(
			['type' => 'string', 'classes' => [Throwable::class]],
			$properties->methodReturn(Throwable::class, 'getMessage', false),
		);
	}

	public function testACallReadingAnUnknownOrUnreadableVariableHasNoType(): void
	{
		$properties = new TemplateClassProperties(self::getContainer());
		$call = new FuncCall(new Name('strlen'), [new Arg(new Variable('value'))]);

		self::assertNull($properties->builtinCallType($call, []));
		self::assertNull($properties->builtinCallType($call, ['value' => 'array<']));
		self::assertSame('int<0, max>', $properties->builtinCallType($call, ['value' => 'string']));
		$count = new FuncCall(new Name('count'), [new Arg(new Array_([new ArrayItem(new Variable('value'))]))]);
		self::assertNull($properties->builtinCallType($count, []));
		self::assertSame('1', $properties->builtinCallType($count, ['value' => 'string']));
	}

}
