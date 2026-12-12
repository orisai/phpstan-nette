<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_map;
use function dirname;
use function sort;
use function spl_object_id;
use function str_replace;
use function strlen;
use function substr;

// PHPStan's rich parse leaves the namespacedName of an anonymous class uninitialized (AnonymousClassNode replaces the
// node the NameResolver named) until PHPStan reflects that class in the same process, so a declaration's name is read
// through DeclaredNames only; the library's own code writing the property is listed.
final class DeclaredNamesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const WRITERS = [
		'Component/Tracing/ModelledMembers.php',
		'Latte/Postprocess/DiagnosticMaterializer.php',
		'Latte/Reflection/LatteTemplateSourceLocator.php',
	];

	public function testTheRichParseOfAnAnonymousClassHasNoName(): void
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);
		$ast = $parser->parseString(<<<'PHP'
<?php

namespace App;

function helper(): void
{
}

final class Named
{

	public function make(): object
	{
		return new class {

		};
	}

}
PHP);
		$classes = (new NodeFinder())->findInstanceOf($ast, ClassLike::class);
		self::assertCount(2, $classes);
		self::assertSame('App\Named', DeclaredNames::ofClass($classes[0]));
		self::assertFalse(isset($classes[1]->namespacedName));
		self::assertNull(DeclaredNames::ofClass($classes[1]));
		$function = (new NodeFinder())->findFirstInstanceOf($ast, Function_::class);
		self::assertNotNull($function);
		self::assertSame('App\helper', DeclaredNames::ofFunction($function));
	}

	public function testNamespacedNameIsReadThroughDeclaredNamesOnly(): void
	{
		$src = dirname(__DIR__, 3) . '/src/';
		$parser = (new ParserFactory())->createForHostVersion();
		$readers = [];
		$writers = [];
		foreach (Finder::findFiles('*.php')->from($src) as $file) {
			$path = str_replace('\\', '/', substr((string) $file, strlen($src)));
			$ast = $parser->parse(FileSystem::read((string) $file)) ?? [];
			$finder = new NodeFinder();
			$written = [];
			foreach ($finder->findInstanceOf($ast, Assign::class) as $assign) {
				$written[spl_object_id($assign->var)] = true;
			}

			foreach ($finder->findInstanceOf($ast, PropertyFetch::class) as $fetch) {
				if (!$fetch->name instanceof Identifier || $fetch->name->toString() !== 'namespacedName') {
					continue;
				}

				if (isset($written[spl_object_id($fetch)])) {
					$writers[$path] = true;
				} else {
					$readers[$path] = true;
				}
			}
		}

		$readers = array_map('strval', array_keys($readers));
		$writers = array_map('strval', array_keys($writers));
		sort($writers);
		self::assertSame(['Support/DeclaredNames.php'], $readers);
		self::assertSame(self::WRITERS, $writers);
	}

}
