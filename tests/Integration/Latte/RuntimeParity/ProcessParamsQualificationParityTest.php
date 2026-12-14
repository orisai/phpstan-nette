<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\RuntimeParity;

use Latte\Engine;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersion;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\ProcessParamsQualificationFixture;
use function array_key_exists;
use function array_keys;
use function get_object_vars;
use function in_array;
use function restore_error_handler;
use function set_error_handler;
use function strtolower;
use const PHP_VERSION_ID;

/**
 * Each assertion pairs what the installed Latte registers off ProcessParamsQualificationFixture with what
 * TemplateTypeCustoms decides for it.
 */
final class ProcessParamsQualificationParityTest extends BaseTestCase
{

	public function testPublicInstanceMethodWithFilterDocTagQualifiesWhereTheLineReadsDocTags(): void
	{
		$this->assertParity('filter', 'docFilter', self::readsDocTags());
	}

	public function testPublicInstanceMethodWithFunctionDocTagQualifiesWhereTheLineReadsDocTags(): void
	{
		$this->assertParity('function', 'docFunction', self::readsDocTags());
	}

	/** A public static method with a filter doc tag qualifies, on the vendor side and on ours. */
	public function testPublicStaticMethodWithFilterDocTagQualifiesWhereTheLineReadsDocTags(): void
	{
		$this->assertParity('filter', 'docStaticFilter', self::readsDocTags());
	}

	/** A private method with a filter doc tag never qualifies, on either side. */
	public function testPrivateMethodWithFilterDocTagNeverQualifiesOnEitherSide(): void
	{
		$this->assertParity('filter', 'docPrivateFilter', false);
	}

	public function testUntaggedPublicMethodNeverQualifiesOnEitherSide(): void
	{
		$this->assertParity('filter', 'untaggedPublic', false);
		$this->assertParity('function', 'untaggedPublic', false);
	}

	/** The vendor matches the filter doc tag as a plain substring, so a docblock merely containing it qualifies too. */
	public function testDocCommentSubstringMatchQualifiesWhereTheLineReadsDocTags(): void
	{
		$this->assertParity('filter', 'substringBug', self::readsDocTags());
	}

	/** A method carrying both tags registers as a filter and as a function. */
	public function testMethodWithBothTagsQualifiesAsBothFilterAndFunctionWhereTheLineReadsDocTags(): void
	{
		$this->assertParity('filter', 'bothTags', self::readsDocTags());
		$this->assertParity('function', 'bothTags', self::readsDocTags());
	}

	/**
	 * #[TemplateFilter] alone qualifies exactly where the runtime reads attributes: Latte 2 on PHP 8, Latte 3; the
	 * model gates on its PhpVersion.
	 */
	public function testAttributeOnlyMethodQualifiesExactlyWhenTheRuntimeReadsAttributes(): void
	{
		$this->assertParity('filter', 'attrOnlyFilter', PHP_VERSION_ID >= 80000);
	}

	private function assertParity(string $kind, string $method, bool $expected): void
	{
		[$filters, $functions] = $this->realRegistrations();
		$real = $kind === 'filter' ? $filters : $functions;
		self::assertSame($expected, in_array(strtolower($method), $real, true), "runtime registration of $method");

		$model = $kind === 'filter'
			? $this->model()->filtersFor(ProcessParamsQualificationFixture::class)
			: $this->model()->functionsFor(ProcessParamsQualificationFixture::class);
		self::assertSame($expected, array_key_exists(strtolower($method), $model), "model entry for $method");
	}

	/** Latte 2 and 3.0 read the docblock tags; 3.1's Helpers::inspectParamsClass() reads attributes only. */
	private static function readsDocTags(): bool
	{
		return InstalledVersionsGuard::latteLine() !== ShapeFamily::LATTE_31;
	}

	/**
	 * What the installed line's render path registers off the fixture, names lowercased.
	 *
	 * @return array{list<string>, list<string>}
	 */
	private function realRegistrations(): array
	{
		$engine = new Engine();
		$params = new ProcessParamsQualificationFixture();

		set_error_handler(static fn (): bool => true);
		try {
			if (InstalledVersionsGuard::latteLine() === ShapeFamily::LATTE_31) {
				(new ReflectionMethod('Latte\Helpers', 'resolveParams'))->invoke(null, $engine, $params);
			} else {
				$method = new ReflectionMethod($engine, 'processParams');
				$method->setAccessible(true);
				$method->invoke($engine, $params);
			}
		} finally {
			restore_error_handler();
		}

		if (InstalledVersionsGuard::latteMajor() === 2) {
			$functionsProperty = new ReflectionProperty($engine, 'functions');
			$functionsProperty->setAccessible(true);
			$functions = get_object_vars($functionsProperty->getValue($engine));
		} else {
			/** @var array<string, callable(mixed...): mixed> $functions */
			$functions = (new ReflectionMethod($engine, 'getFunctions'))->invoke($engine);
		}

		return [self::lowerKeys($engine->getFilters()), self::lowerKeys($functions)];
	}

	/**
	 * @param array<int|string, mixed> $map
	 * @return list<string>
	 */
	private static function lowerKeys(array $map): array
	{
		$names = [];
		foreach (array_keys($map) as $name) {
			$names[] = strtolower((string) $name);
		}

		return $names;
	}

	private function model(): TemplateTypeCustoms
	{
		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionSimpleParser');

		return new TemplateTypeCustoms(new PhpVersion(PHP_VERSION_ID), $parser, TestAdapter::factory());
	}

}
