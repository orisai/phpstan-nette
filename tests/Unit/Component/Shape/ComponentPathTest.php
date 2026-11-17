<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Shape;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\PathContainer;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Throwable;
use function sprintf;

final class ComponentPathTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function splitProvider(): iterable
	{
		yield 'single' => ['bar', ['bar']];
		yield 'pair' => ['bar-baz', ['bar', 'baz']];
		yield 'triple' => ['a-b-c', ['a', 'b', 'c']];
		yield 'trailing separator' => ['bar-', ['bar', '']];
		yield 'leading separator' => ['-baz', ['', 'baz']];
		yield 'doubled separator' => ['bar--baz', ['bar', '', 'baz']];
		yield 'only separator' => ['-', ['', '']];
		yield 'empty' => ['', ['']];
		yield 'numeric' => ['0-field', ['0', 'field']];
		yield 'underscores are one segment' => ['a_b', ['a_b']];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider splitProvider
	 */
	public function testSplit(string $name, array $expected): void
	{
		self::assertSame($expected, ComponentPath::split($name));
	}

	public function testSplitUsesTheVendorSeparator(): void
	{
		self::assertSame(['a', 'b'], ComponentPath::split('a' . IComponent::NameSeparator . 'b'));
	}

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function segmentProvider(): iterable
	{
		yield 'alphanumeric' => ['bar', true];
		yield 'digits' => ['0', true];
		yield 'underscore' => ['a_b', true];
		yield 'mixed case and digits' => ['Bar9', true];
		yield 'empty' => ['', false];
		yield 'space' => ['a b', false];
		yield 'dot' => ['a.b', false];
		yield 'separator itself' => ['-', false];
	}

	/** @dataProvider segmentProvider */
	public function testIsValidSegmentMatchesTheVendorNameRegexp(string $segment, bool $valid): void
	{
		self::assertSame($valid, ComponentPath::isValidSegment($segment));

		// The vendor is the oracle: addComponent() applies the SAME private NameRegexp, so a name it
		// accepts is exactly a name that could ever be found by getComponent().
		$container = new PathContainer();
		$accepted = true;
		try {
			$container[$segment] = new PathContainer();
		} catch (Throwable $e) {
			$accepted = false;
		}

		self::assertSame($valid, $accepted, sprintf("vendor disagreed about segment '%s'", $segment));
	}

	public function testARegistrationNameIsValidExactlyWhenItIsAValidSegment(): void
	{
		self::assertTrue(ComponentPath::isValidRegistrationName('bar'));
		self::assertFalse(ComponentPath::isValidRegistrationName('bar-baz'));
	}

}
