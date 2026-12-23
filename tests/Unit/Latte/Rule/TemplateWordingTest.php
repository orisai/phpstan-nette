<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Generator;
use OriPhpstan\Nette\Latte\Rule\TemplateWording;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\Wording\LatteTpl_wording_1a2b3c4d;
use Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\Wording\LatteTpl_wording_older_1a2b3c4d;

final class TemplateWordingTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @dataProvider provideTexts
	 */
	public function testTheTextNamesWhatIsWritten(string $text, string $expected): void
	{
		self::assertTrue(TemplateWording::concerns($text));

		foreach ([LatteTpl_wording_1a2b3c4d::class, LatteTpl_wording_older_1a2b3c4d::class] as $class) {
			$reflection = self::createReflectionProvider()->getClass($class);
			self::assertSame($expected, TemplateWording::of($reflection)->reword($text), $class);
		}
	}

	/**
	 * @return Generator<string, array{string, string}>
	 */
	public function provideTexts(): Generator
	{
		$class = 'LatteTpl_a_latte_1a2b3c4d';

		yield 'the main content' => ["Method $class::latteMain() has x.", 'File has x.'];
		yield 'a block' => ["Method $class::blockCol_value() has x.", 'Block col-value has x.'];
		yield 'a snippet' => ["Method $class::blockSnippet_s() has x.", 'Snippet s has x.'];
		yield 'the unnamed snippet' => ["Method $class::blockSnippet_() has x.", 'Snippet has x.'];
		yield 'a block of a dynamic name' => ["Method $class::blockName() has x.", 'Block $name has x.'];
		yield 'a quoted dynamic name' => ["Method $class::block_x_() has x.", 'Block "x,$a|" has x.'];
		yield 'a block of an attribute' => ["Method $class::blockAttr() has x.", 'Block $name has x.'];
		yield 'a snippet of a dynamic name' => ["Method $class::block1() has x.", 'Snippet $id has x.'];
		yield 'a parameter' => [
			"Parameter #3 \$a of method $class::blockCol_value() expects int.",
			'Parameter $a of block col-value expects int.',
		];

		yield 'a parameter without a position' => [
			"Parameter \$a of method $class::latteMain() has x.",
			'Parameter $a of the file has x.',
		];

		yield 'a declared variable' => ["Static property $class::\$prop_0_list (int) is x.", 'Variable $list (int) is x.'];
		yield 'a declared variable as a property' => ["Property $class::\$prop_12_a_b is x.", 'Variable $a_b is x.'];
		yield 'the class' => ["Class $class is x.", 'Template is x.'];
		yield 'the class in a sentence' => ["Call to x() of class $class.", 'Call to x() of the template.'];
		yield 'the object' => ["Dumped type: \$this($class)", 'Dumped type: $this(Latte\Runtime\Template)'];
		yield 'a member the template calls itself' => [
			"Call to an undefined method $class::nope().",
			'Call to an undefined method Latte\Runtime\Template::nope().',
		];
	}

	public function testTheFileIsNamedWithoutTheClass(): void
	{
		self::assertSame(
			'File has x.',
			TemplateWording::of(null)->reword('Method LatteTpl_a_latte_1a2b3c4d::latteMain() has x.'),
		);
	}

	public function testAFindingOfTheCompiledCode(): void
	{
		self::assertTrue(TemplateWording::isOfCompiledCode('variable.undefined', 'Undefined variable: $ʟ_tmp'));
		self::assertTrue(TemplateWording::isOfCompiledCode(
			'property.unusedType',
			'Static property LatteTpl_a_latte_1a2b3c4d::$prop_0_x (int|null) is never assigned null.',
		));
		self::assertFalse(
			TemplateWording::isOfCompiledCode('orisai.nette.latte.parseError', 'Forbidden variable $ʟ_tmp'),
		);
		self::assertFalse(TemplateWording::isOfCompiledCode('property.unusedType', 'Property A::$b (int|null) is x.'));
		self::assertFalse(TemplateWording::isOfCompiledCode(
			'assign.propertyType',
			'Static property LatteTpl_a_latte_1a2b3c4d::$prop_0_x (int) does not accept string.',
		));
		self::assertFalse(TemplateWording::concerns('Method A::latteMain() has x.'));
	}

}
