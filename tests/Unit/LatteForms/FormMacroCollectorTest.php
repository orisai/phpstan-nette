<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\LatteForms\FormMacroCollector;
use OriPhpstan\Nette\LatteForms\LatteFormsCodeVersion;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_map;
use function basename;
use function dirname;
use function glob;
use function implode;
use function in_array;
use function sha1;
use function substr;

final class FormMacroCollectorTest extends BaseTestCase
{

	private const FIXTURE_DIR = 'tests/Unit/LatteForms/Fixtures';

	private const LATTE_2_ONLY = ['input-error-bare.latte'];

	public function testMacroFormOpenerCarriesEveryMacroReferenceKind(): void
	{
		$sites = $this->sitesFor('macro-form.latte');

		self::assertCount(1, $sites);
		self::assertSame('registrationForm', $sites[0]->getFormName());
		self::assertSame(1, $sites[0]->getLine());
		self::assertSame(
			[
				[ControlReference::KIND_LABEL, 'email', '', 2],
				[ControlReference::KIND_INPUT, 'email', '', 3],
				[ControlReference::KIND_LABEL, 'password', '', 4],
				[ControlReference::KIND_INPUT, 'password', '', 5],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testFormNameAttributeOpensScopeAndEveryOtherTagIsAReference(): void
	{
		$sites = $this->sitesFor('attr-form.latte');

		self::assertCount(1, $sites);
		self::assertSame('attrForm', $sites[0]->getFormName());
		self::assertSame(1, $sites[0]->getLine());
		self::assertSame(
			[
				[ControlReference::KIND_NAME_ATTR, 'email', '', 2],
				[ControlReference::KIND_NAME_ATTR, 'email', '', 3],
				[ControlReference::KIND_NAME_ATTR, 'country', '', 4],
				[ControlReference::KIND_NAME_ATTR, 'note', '', 5],
				[ControlReference::KIND_NAME_ATTR, 'send', '', 6],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testSelfClosingFormAttributeScopeEndsImmediately(): void
	{
		$sites = $this->sitesFor('attr-form-self-closing.latte');

		self::assertCount(1, $sites);
		self::assertSame('emptyForm', $sites[0]->getFormName());
		self::assertSame([], $this->tuples($sites[0]));
	}

	public function testFormTagMatchIsCaseInsensitive(): void
	{
		$sites = $this->sitesFor('attr-form-uppercase.latte');

		self::assertCount(1, $sites);
		self::assertSame('upperForm', $sites[0]->getFormName());
		self::assertSame(
			[[ControlReference::KIND_NAME_ATTR, 'upperControl', '', 2]],
			$this->tuples($sites[0]),
		);
	}

	public function testMacroContainerNestingComposesContainerPaths(): void
	{
		$sites = $this->sitesFor('containers.latte');

		self::assertCount(1, $sites);
		self::assertSame('orderForm', $sites[0]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, 'note', '', 2],
				[ControlReference::KIND_CONTAINER, 'address', '', 3],
				[ControlReference::KIND_INPUT, 'street', 'address', 4],
				[ControlReference::KIND_CONTAINER, 'geo', 'address', 5],
				[ControlReference::KIND_INPUT, 'lat', 'address/geo', 6],
				[ControlReference::KIND_INPUT, 'total', '', 9],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testAttributeContainerScopeIsBoundedByItsHtmlElement(): void
	{
		$sites = $this->sitesFor('container-attr.latte');

		self::assertCount(1, $sites);
		self::assertSame('attrContainerForm', $sites[0]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_CONTAINER, 'question', '', 2],
				[ControlReference::KIND_NAME_ATTR, 'text', 'question', 3],
				[ControlReference::KIND_NAME_ATTR, 'afterFieldset', '', 5],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testDynamicArgumentsYieldDynamicSegmentsAndKeepTheDynamicContainerBody(): void
	{
		$sites = $this->sitesFor('dynamic.latte');

		self::assertCount(1, $sites);
		self::assertNull($sites[0]->getFormName());
		self::assertSame(1, $sites[0]->getLine());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, '*', '', 2],
				[ControlReference::KIND_INPUT, 'staticControl', '', 3],
				[ControlReference::KIND_CONTAINER, '*', '', 4],
				[ControlReference::KIND_INPUT, 'hiddenByDynamicContainer', '*', 5],
				[ControlReference::KIND_INPUT, 'afterDynamicContainer', '', 7],
			],
			$this->tuples($sites[0]),
		);
		self::assertSame(
			[[[2, '*']], [], [[4, '*']], [[4, '*']], []],
			array_map(
				static fn (ControlReference $reference): array => $reference->getDynamicNames(),
				$sites[0]->getReferences(),
			),
		);
	}

	public function testValuesInNamesAreDynamicSegmentsNamingTheirMacros(): void
	{
		$sites = $this->sitesFor('rows.latte');

		self::assertCount(1, $sites);
		self::assertSame(
			[
				[ControlReference::KIND_CONTAINER, 'rows-*', '', 3],
				[ControlReference::KIND_INPUT, 'name', 'rows/*', 4],
				[ControlReference::KIND_CONTAINER, 'rows-*', '', 6],
				[ControlReference::KIND_LABEL, 'name', 'rows/*', 6],
				[ControlReference::KIND_INPUT, 'rows-*-name', '', 7],
				[ControlReference::KIND_NAME_ATTR, 'rows-*-name', '', 8],
				[ControlReference::KIND_CONTAINER, 'a-rows-*-inner', '', 9],
				[ControlReference::KIND_NAME_ATTR, 'x', 'a/rows/*/inner', 9],
				[ControlReference::KIND_CONTAINER, 'rows', '', 10],
				[ControlReference::KIND_CONTAINER, '*', 'rows', 11],
				[ControlReference::KIND_INPUT_ERROR, 'name', 'rows/*', 11],
				[ControlReference::KIND_INPUT, '*', '', 13],
				[ControlReference::KIND_CONTAINER, '*', '', 14],
				[ControlReference::KIND_INPUT, 'y', '*', 14],
				[ControlReference::KIND_INPUT, null, '', 15],
				[ControlReference::KIND_INPUT, null, '', 16],
			],
			$this->tuples($sites[0]),
		);
		self::assertSame(
			[
				[[3, 'rows-*']],
				[[3, 'rows-*']],
				[[6, 'rows-*']],
				[[6, 'rows-*']],
				[[7, 'rows-*-name']],
				[[8, 'rows-*-name']],
				[[9, 'a-rows-*-inner']],
				[[9, 'a-rows-*-inner']],
				[],
				[[11, '*']],
				[[11, '*']],
				[[13, '*']],
				[[14, '*']],
				[[14, '*']],
				[],
				[],
			],
			array_map(
				static fn (ControlReference $reference): array => $reference->getDynamicNames(),
				$sites[0]->getReferences(),
			),
		);
	}

	/**
	 * Latte 2 wraps an unquoted word in double quotes, so rows-$id interpolates; Latte 3 parses it as the subtraction
	 * 'rows' - $id, which names nothing.
	 */
	public function testAnUnbracedVariableInANameIsInterpolatedOnLatte2Only(): void
	{
		$sites = TestAdapter::create()->extractFacts(
			"{form rowsForm}\n\t{foreach \$form['rows']->getContainers() as \$id => \$row}\n"
			. "\t\t{formContainer rows-\$id}{input name}{/formContainer}\n\t\t{input rows-\$id-name}\n"
			. "\t{/foreach}\n{/form}\n",
			'rows-subtraction.latte',
		)->getFormSites();

		self::assertCount(1, $sites);
		self::assertSame(
			InstalledVersionsGuard::latteMajor() === 2
				? [
					[ControlReference::KIND_CONTAINER, 'rows-*', '', 3],
					[ControlReference::KIND_INPUT, 'name', 'rows/*', 3],
					[ControlReference::KIND_INPUT, 'rows-*-name', '', 4],
				]
				: [
					[ControlReference::KIND_CONTAINER, null, '', 3],
					[ControlReference::KIND_INPUT, null, '', 4],
				],
			$this->tuples($sites[0]),
		);
	}

	public function testReferencesOutsideAnyFormScopeAreOfNoSite(): void
	{
		$sites = $this->sitesFor('outside-form.latte');

		self::assertCount(1, $sites);
		self::assertSame('realForm', $sites[0]->getFormName());
		self::assertSame(4, $sites[0]->getLine());
		self::assertSame(
			[[ControlReference::KIND_INPUT, 'realControl', '', 5]],
			$this->tuples($sites[0]),
		);
	}

	public function testNestedFormScopesAttachReferencesToTheInnermostOne(): void
	{
		$sites = $this->sitesFor('nested-forms.latte');

		self::assertCount(2, $sites);
		self::assertSame('outerForm', $sites[0]->getFormName());
		self::assertSame(1, $sites[0]->getLine());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, 'outerControl', '', 2],
				[ControlReference::KIND_INPUT, 'outerAfter', '', 6],
			],
			$this->tuples($sites[0]),
		);
		self::assertSame('innerForm', $sites[1]->getFormName());
		self::assertSame(3, $sites[1]->getLine());
		self::assertSame(
			[[ControlReference::KIND_INPUT, 'innerControl', '', 4]],
			$this->tuples($sites[1]),
		);
	}

	public function testFormContextOpensItsOwnScope(): void
	{
		$sites = $this->sitesFor('form-context.latte');

		self::assertCount(2, $sites);
		self::assertSame('outerCtxForm', $sites[0]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, 'outerCtxControl', '', 2],
				[ControlReference::KIND_INPUT, 'backOnOuter', '', 6],
			],
			$this->tuples($sites[0]),
		);
		self::assertSame('otherForm', $sites[1]->getFormName());
		self::assertSame(3, $sites[1]->getLine());
		self::assertSame(
			[[ControlReference::KIND_INPUT, 'otherControl', '', 4]],
			$this->tuples($sites[1]),
		);
	}

	public function testControlPartsAreDroppedWhileDashedNamesStayRawAndContainerPathsAreSplit(): void
	{
		$sites = $this->sitesFor('parts-and-paths.latte');

		self::assertCount(1, $sites);
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, 'radios', '', 2],
				[ControlReference::KIND_LABEL, 'radios', '', 3],
				[ControlReference::KIND_INPUT, 'address-street', '', 4],
				[ControlReference::KIND_NAME_ATTR, 'address-city', '', 5],
				[ControlReference::KIND_CONTAINER, 'nested-box', '', 6],
				[ControlReference::KIND_INPUT, 'inner', 'nested/box', 7],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testMacroScopesSurviveTheCloseOfAnHtmlElementOpenedBeforeThem(): void
	{
		$sites = $this->sitesFor('interleaved-scopes.latte');

		self::assertCount(2, $sites);
		self::assertSame('interleavedForm', $sites[0]->getFormName());
		self::assertSame(
			[[ControlReference::KIND_INPUT, 'afterDiv', '', 2]],
			$this->tuples($sites[0]),
		);
		self::assertSame('containerInterleave', $sites[1]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_CONTAINER, 'box', '', 5],
				[ControlReference::KIND_INPUT, 'inBox', 'box', 6],
			],
			$this->tuples($sites[1]),
		);
	}

	public function testInputErrorIsCollectedOnlyWhenItNamesAControl(): void
	{
		$sites = $this->sitesFor('input-error.latte');

		self::assertCount(1, $sites);
		self::assertSame('errorForm', $sites[0]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT_ERROR, 'email', '', 2],
				[ControlReference::KIND_CONTAINER, 'address', '', 3],
				[ControlReference::KIND_INPUT_ERROR, 'street', 'address', 4],
				[ControlReference::KIND_INPUT_ERROR, 'nested-city', '', 6],
				[ControlReference::KIND_INPUT_ERROR, '*', '', 7],
				[ControlReference::KIND_INPUT_ERROR, null, '', 8],
				[ControlReference::KIND_INPUT, 'email', '', 9],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testBareClosingTagsCloseTheNearestOpenBody(): void
	{
		$sites = $this->sitesFor('bare-closer.latte');

		self::assertCount(1, $sites);
		self::assertSame('bareForm', $sites[0]->getFormName());
		self::assertSame(
			[
				[ControlReference::KIND_INPUT, 'insideIf', '', 3],
				[ControlReference::KIND_INPUT, 'afterIf', '', 5],
			],
			$this->tuples($sites[0]),
		);
	}

	public function testCommentsAndDoctypeAreNotElements(): void
	{
		$sites = $this->sitesFor('html-noise.latte');

		self::assertCount(1, $sites);
		self::assertSame('noiseForm', $sites[0]->getFormName());
		self::assertSame(3, $sites[0]->getLine());
		self::assertSame(
			[[ControlReference::KIND_NAME_ATTR, 'realControl', '', 5]],
			$this->tuples($sites[0]),
		);
	}

	public function testCachedSitesAreStoredAsPlainArraysAndRebuildAcrossInstances(): void
	{
		// The cache outlives any one shape of these classes: a serialized object graph would be revived into whatever
		// the classes look like on the next run.
		$root = $this->projectRoot();
		$relPath = self::FIXTURE_DIR . '/attr-form-uppercase.latte';
		$directory = TempDirectory::path('latteforms-collector-test');
		$cache = new LatteAnalysisCache($directory, 'testv1');
		$universe = new LatteUniverse([$root . '/' . self::FIXTURE_DIR], $root);

		$sites = (new FormMacroCollector($universe, TestAdapter::accessor(), $cache))->sitesFor($relPath);
		self::assertCount(1, $sites);

		self::assertSame(
			[
				'sites' => [
					[
						'formName' => 'upperForm',
						'line' => 1,
						'references' => [
							[
								'kind' => ControlReference::KIND_NAME_ATTR,
								'name' => 'upperControl',
								'containerPath' => [],
								'line' => 2,
								'guarded' => false,
								'dynamicNames' => [],
								'ofFormVariable' => true,
								'proofs' => [],
								'ofLabel' => false,
							],
						],
						'outlets' => [],
						'scope' => false,
						'scopeBlock' => null,
					],
				],
				'regions' => [],
			],
			$cache->readContentAddressed(
				sha1(FileSystem::read($root . '/' . $relPath)),
				'latteforms-macros-v5|' . TestAdapter::accessor()->get()->family()->id() . '|'
				. LatteFormsCodeVersion::get() . '|' . TestAdapter::accessor()->get()->factsSalt(),
			),
		);
		self::assertNull(
			$cache->readContentAddressed(sha1(FileSystem::read($root . '/' . $relPath)), 'latteforms-macros-v5'),
		);

		$reloaded = (new FormMacroCollector(
			$universe,
			TestAdapter::accessor(),
			new LatteAnalysisCache($directory, 'testv1'),
		))
			->sitesFor($relPath);
		self::assertCount(1, $reloaded);
		self::assertSame('upperForm', $reloaded[0]->getFormName());
		self::assertSame(
			[[ControlReference::KIND_NAME_ATTR, 'upperControl', '', 2]],
			$this->tuples($reloaded[0]),
		);

		$cache->clear();
	}

	/**
	 * The sites are read by the harvested engine: one with another syntax reads the same source again, never the sites
	 * the default syntax stored.
	 */
	public function testAnotherHarvestedEngineReadsTheSitesAgain(): void
	{
		$root = $this->projectRoot();
		$relPath = self::FIXTURE_DIR . '/macro-form.latte';
		$directory = TempDirectory::path('latteforms-collector-test');
		$cache = new LatteAnalysisCache($directory, 'testv1');
		$universe = new LatteUniverse([$root . '/' . self::FIXTURE_DIR], $root);
		$loader = InstalledVersionsGuard::latteMajor() === 2
			? $root . '/tests/Integration/Latte/Latte2/Fixtures/engine-loader-text-double.php'
			: $root . '/tests/Unit/Latte/Customs/Latte3/Fixtures/engine-loader-text-double.php';
		$double = TestAdapter::accessor(TestAdapter::harvester(new EngineSource(null, $loader), $universe));

		$plain = (new FormMacroCollector($universe, TestAdapter::accessor(), $cache))->sitesFor($relPath);
		self::assertSame(
			['registrationForm'],
			array_map(static fn (FormSite $site): ?string => $site->getFormName(), $plain),
		);
		self::assertSame([], (new FormMacroCollector($universe, $double, $cache))->sitesFor($relPath));
		self::assertEquals(
			$plain,
			(new FormMacroCollector($universe, TestAdapter::accessor(), $cache))->sitesFor($relPath),
		);

		$cache->clear();
	}

	public function testUnknownTemplateYieldsNoSites(): void
	{
		self::assertSame([], $this->collector()->sitesFor(self::FIXTURE_DIR . '/does-not-exist.latte'));
	}

	/**
	 * @dataProvider provideFixtureFiles
	 */
	public function testEveryFixtureIsAValidLatteTemplate(string $file): void
	{
		if (InstalledVersionsGuard::latteMajor() !== 2 && in_array(basename($file), self::LATTE_2_ONLY, true)) {
			self::markTestSkipped(basename($file) . ' is Latte 2 syntax');
		}

		$source = FileSystem::read($file);
		$relativePath = self::FIXTURE_DIR . '/' . basename($file);
		$result = TestAdapter::create()
			->compile($source, 'LatteFormsFixture' . substr(sha1($source), 0, 8), $relativePath)
			->getResult();

		self::assertNotNull($result->getPhpSource(), basename($file) . ' must compile');
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public function provideFixtureFiles(): iterable
	{
		$files = glob($this->projectRoot() . '/' . self::FIXTURE_DIR . '/*.latte');
		self::assertNotFalse($files);
		self::assertNotCount(0, $files);

		foreach ($files as $file) {
			yield basename($file) => [$file];
		}
	}

	/**
	 * A bare {inputError} reads the last rendered control and names none; only Latte 2 FormMacros accepts it.
	 *
	 * @group latte2
	 */
	public function testBareInputErrorIsNotAReference(): void
	{
		$sites = $this->sitesFor('input-error-bare.latte');

		self::assertCount(1, $sites);
		self::assertSame([[ControlReference::KIND_INPUT, 'email', '', 2]], $this->tuples($sites[0]));
	}

	public function testExistenceGuardsMarkOnlyTheReferencesTheyName(): void
	{
		$sites = $this->sitesFor('guards.latte');

		self::assertCount(1, $sites);
		self::assertSame(
			[
				['before', '', true],
				['after', '', true],
				['block', '', true],
				['sibling', '', false],
				['wrapped', '', true],
				['notAComponentGuard', '', false],
				['opaque', '', true],
				['address', '', false],
				['street', 'address', true],
				['city', 'address', false],
				['plain', '', false],
			],
			$this->guardTuples($sites[0]),
		);
	}

	private function collector(): FormMacroCollector
	{
		$root = $this->projectRoot();

		return new FormMacroCollector(
			new LatteUniverse([$root . '/' . self::FIXTURE_DIR], $root),
			TestAdapter::accessor(),
		);
	}

	/**
	 * @return list<FormSite>
	 */
	private function sitesFor(string $fixture): array
	{
		return $this->collector()->sitesFor(self::FIXTURE_DIR . '/' . $fixture);
	}

	/**
	 * @return list<array{string, string|null, string, int}>
	 */
	private function tuples(FormSite $site): array
	{
		$tuples = [];
		foreach ($site->getReferences() as $reference) {
			$tuples[] = [
				$reference->getKind(),
				$reference->getName(),
				implode('/', $reference->getContainerPath()),
				$reference->getLine(),
			];
		}

		return $tuples;
	}

	/**
	 * @return list<array{string|null, string, bool}>
	 */
	private function guardTuples(FormSite $site): array
	{
		$tuples = [];
		foreach ($site->getReferences() as $reference) {
			$tuples[] = [
				$reference->getName(),
				implode('/', $reference->getContainerPath()),
				$reference->isGuarded(),
			];
		}

		return $tuples;
	}

	private function projectRoot(): string
	{
		return dirname(__DIR__, 3);
	}

}
