<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Nette\Utils\Finder;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedMailerLocator;
use function array_keys;
use function dirname;
use function file_put_contents;
use function getenv;
use function ksort;
use function realpath;
use function str_replace;
use const SORT_STRING;

/**
 * The render facts with the template-class candidates and createTemplate() shapes the walk reads off the bodies it
 * follows, against those read off the bodies the trace runs, over every class of the corpora.
 *
 * @group latte31
 * @group nette33
 * @group componentModel4
 */
final class BodyPassParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = 'Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\';

	private const Corpora = [
		'app' => [__DIR__ . '/Fixtures/App', __DIR__ . '/Fixtures/presenter-mapping-container-loader.php'],
		'fleet' => [__DIR__ . '/Fixtures/Fleet', __DIR__ . '/Fixtures/fleet-mapping-container-loader.php'],
		'latteForms' => [__DIR__ . '/../../LatteForms/Fixtures', null],
	];

	// The candidates the bodies the trace runs give are the walk's on every class but one whose own came from a static
	// method nothing calls. Every other difference is in the control createTemplate() is given.
	private const DIFFERENCES = [
		// a library control's createTemplate() calls parent::createTemplate(): the walk read that body for the template
		// class only, the trace runs it, and the vendor's Control::createTemplate() it reaches is given the control itself
		'App\\GenericBaseControlDescendantFixture' => ['createTemplateControl'],
		'App\\GenericBindingBareExtendsFixture' => ['createTemplateControl'],
		'App\\GenericBindingUnresolvableArgFixture' => ['createTemplateControl'],
		'App\\LegacyBaseControlDescendantFixture' => ['createTemplateControl'],
		'App\\NamespacedBaseControlDescendantFixture' => ['createTemplateControl'],
		'App\\VendorBuiltTemplateControl' => ['createTemplateControl'],
		'App\\VendorTypedTemplateControl' => ['createTemplateControl'],
		// the same, and another call creates a template with no control: the two disagree
		'App\\TemplateClassAgreementFixture' => ['createTemplateControl'],
		'App\\TemplateClassConflictFixture' => ['createTemplateControl'],
		// the ancestor's createTemplate() the override does not call never runs (ruling 2026-11-18: code that is never
		// called is not traced; TemplateClassParityTest): only the override's own factory call, with no control
		'App\\Menu\\BasicMenuControl' => ['createTemplateControl'],
		'App\\Menu\\PlainMenuControl' => ['createTemplateControl'],
		'App\\Menu\\ProjectMenuControl' => ['createTemplateControl'],
		// a static method nothing calls creates no template (ruling 2026-11-18)
		'App\\DeadOverrideControl' => ['templateClass', 'templateClassCandidates'],
	];

	public function testTheTracedBodiesAgreeWithTheWalkButForTheListedDifferences(): void
	{
		$roots = [];
		foreach (self::Corpora as [$directory]) {
			$roots[] = self::real($directory);
		}

		$differences = [];
		$parts = [];
		foreach (self::Corpora as [$directory, $loader]) {
			$root = self::real($directory);
			$walk = new PhpRenderWalk(
				self::createReflectionProvider(),
				new MethodSummaries($this->parser('currentPhpVersionRichParser'), $this->parser('php8Parser'), $roots),
				$roots,
				new TemplateFactoryDefaultResolver(null),
				new DiscoveryResolver($loader, [], dirname($root)),
				null,
				[],
				[new LocatedMailerLocator()],
			);
			$traced = $walk->withBodiesFromTrace();
			foreach ($this->classNames($root) as $className) {
				$old = $walk->factsFor($className)->toArray();
				$new = $traced->factsFor($className)->toArray();
				foreach ($old as $part => $value) {
					if ($value !== $new[$part]) {
						$differences[$className][$part] = ['old' => $value, 'new' => $new[$part]];
						$parts[str_replace(self::FIXTURES, '', $className)][] = $part;
					}
				}
			}
		}

		ksort($differences, SORT_STRING);
		ksort($parts, SORT_STRING);
		$dump = getenv('BODY_PARITY_DUMP');
		if ($dump !== false) {
			file_put_contents($dump, Json::encode($differences, Json::PRETTY));
		}

		$expected = self::DIFFERENCES;
		ksort($expected, SORT_STRING);
		self::assertSame($expected, $parts);
	}

	/**
	 * @return list<string>
	 */
	private function classNames(string $root): array
	{
		$names = [];
		foreach (Finder::findFiles('*.php')->from($root) as $file) {
			require_once (string) $file;
			foreach ((new NodeFinder())->findInstanceOf(
				$this->parser('currentPhpVersionRichParser')->parseFile((string) $file),
				Class_::class,
			) as $class) {
				if ($class->namespacedName !== null) {
					$names[$class->namespacedName->toString()] = true;
				}
			}
		}

		ksort($names, SORT_STRING);

		return array_keys($names);
	}

	private static function real(string $path): string
	{
		$real = realpath($path);
		self::assertNotFalse($real);

		return $real;
	}

	private function parser(string $service): Parser
	{
		$parser = self::getContainer()->getService($service);
		self::assertInstanceOf(Parser::class, $parser);

		return $parser;
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/renderFactsSnapshot.neon'];
	}

}
