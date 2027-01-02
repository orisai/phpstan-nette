<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\Support\TypeTags;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\VerbosityLevel;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Support\Fixtures\PrefixedReturns;
use function array_column;
use function array_reverse;
use function implode;
use function sprintf;
use function str_replace;

final class TypeTagsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{string, list<string>, string}>
	 */
	public static function provideTags(): iterable
	{
		yield '@var' => ['var', TypeTags::Var, ' $x'];
		yield '@param' => ['param', TypeTags::Param, ' $x'];
		yield '@return' => ['return', TypeTags::Return, ''];
		yield '@extends' => ['extends', TypeTags::Extends, ''];
	}

	/**
	 * @param list<string> $tags
	 *
	 * @dataProvider provideTags
	 */
	public function testTheOrderIsPhpstans(string $kind, array $tags, string $suffix): void
	{
		$written = [];
		foreach ($tags as $i => $tag) {
			$written[] = ' * @' . $tag . ' ' . self::type($kind, $i) . $suffix;
			foreach ([$written, array_reverse($written)] as $lines) {
				$doc = "/**\n" . implode("\n", $lines) . "\n */";
				$types = array_column(TypeTags::matches($doc, $tags, '\s+(\S+)'), 1);
				self::assertSame(self::type($kind, $i), $types[$i] ?? null);
				self::assertSame($types[$i], self::resolved($kind, $doc), $doc);
			}
		}
	}

	public function testALongerTagIsAnother(): void
	{
		self::assertFalse(TypeTags::areIn('/** @param-out int $x */', TypeTags::Param));
		self::assertFalse(TypeTags::areIn('/** @variable */', TypeTags::Var));
		self::assertTrue(TypeTags::areIn('/** @phpstan-var int $x */', TypeTags::Var));
	}

	public function testAMethodReturnsItsReceiverByTheTagPhpstanTakes(): void
	{
		$returns = [];
		foreach (['plain', 'prefixed', 'overridden', 'other'] as $method) {
			$returns[$method] = FormFactories::returnsReceiver(new ReflectionMethod(PrefixedReturns::class, $method));
		}

		self::assertSame(['plain' => true, 'prefixed' => true, 'overridden' => true, 'other' => false], $returns);
	}

	private static function type(string $kind, int $number): string
	{
		return $kind === 'extends' ? sprintf('ArrayObject<int,%d>', $number) : (string) $number;
	}

	private static function resolved(string $kind, string $doc): ?string
	{
		$resolved = self::getContainer()->getByType(FileTypeMapper::class)->getResolvedPhpDoc(
			null,
			null,
			null,
			null,
			$doc,
		);
		switch ($kind) {
			case 'var':
				$tag = $resolved->getVarTags()['x'] ?? null;

				break;
			case 'param':
				$tag = $resolved->getParamTags()['x'] ?? null;

				break;
			case 'return':
				$tag = $resolved->getReturnTag();

				break;
			default:
				$tag = $resolved->getExtendsTags()['ArrayObject'] ?? null;
		}

		return $tag === null ? null : str_replace(', ', ',', $tag->getType()->describe(VerbosityLevel::precise()));
	}

}
