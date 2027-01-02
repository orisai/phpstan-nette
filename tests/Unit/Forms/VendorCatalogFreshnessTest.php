<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Composer\InstalledVersions;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Catalog\Stub\VendorCatalogFreshness;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function implode;
use function preg_replace;
use function str_replace;

final class VendorCatalogFreshnessTest extends BaseTestCase
{

	private const PACKAGE_COPY = 'nette-forms';

	private const VENDOR_CHOICE_CONTROL = self::PACKAGE_COPY . '/src/Forms/Controls/ChoiceControl.php';

	private const VENDOR_CONTAINER = self::PACKAGE_COPY . '/src/Forms/Container.php';

	private const VENDOR_CHOICE_CONTROL_DESCRIPTION = ' * Choice control that allows single item selection.';

	/** @var list<string> */
	private array $throwawayRoots = [];

	protected function tearDown(): void
	{
		foreach ($this->throwawayRoots as $root) {
			FileSystem::delete($root);
		}

		$this->throwawayRoots = [];

		parent::tearDown();
	}

	public function testTheCommittedVendorFactsStillMatchTheInstalledSource(): void
	{
		$drifts = (new VendorCatalogFreshness())->drifts();

		self::assertSame(
			[],
			$drifts,
			"The forms extension's vendor-derived facts are stale:\n\n" . implode("\n\n", $drifts),
		);
	}

	/**
	 * The gate reads vendor source, not reflection, which answers from the stub: a mutated copy of the vendor source
	 * shows the drift.
	 */
	public function testAPropertyTagVendorAddsToARedeclaredClassIsReported(): void
	{
		foreach (['', 'phpstan-'] as $prefix) {
			$root = $this->rootWithMutated(
				self::VENDOR_CHOICE_CONTROL,
				self::VENDOR_CHOICE_CONTROL_DESCRIPTION,
				self::VENDOR_CHOICE_CONTROL_DESCRIPTION . "\n *\n * @{$prefix}property-read string \$prompt",
			);

			$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

			self::assertCount(1, $drifts);
			self::assertStringContainsString('property-read $prompt', $drifts[0]);
			self::assertStringContainsString(VendorCatalogFreshness::STUB_FIX_HINT, $drifts[0]);
		}
	}

	/**
	 * nette/forms 3.3 demotes `@property-read $selectedItem` to Nette's own `@property-deprecated`, which
	 * PHPStan does not read, so redeclaring the class drops nothing and the stub keeps its own tag.
	 */
	public function testANetteOnlyDeprecatedPropertyTagIsNotGated(): void
	{
		$root = $this->rootWithMutated(
			self::VENDOR_CHOICE_CONTROL,
			self::VENDOR_CHOICE_CONTROL_DESCRIPTION,
			self::VENDOR_CHOICE_CONTROL_DESCRIPTION . "\n *\n * @property-deprecated string \$prompt",
		);

		self::assertSame([], (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts());
	}

	public function testDroppingARestatedPropertyTagFromOurStubIsReported(): void
	{
		$root = $this->rootWithMutated(
			VendorCatalogFreshness::STUB,
			' * @property array<int|string, mixed> $items
 * @property-read mixed $selectedItem',
			' * @property-read mixed $selectedItem',
		);

		$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

		self::assertCount(1, $drifts);
		self::assertStringContainsString('property $items', $drifts[0]);
	}

	public function testAVendorFactoryTheCatalogTypesAndVendorNoLongerDeclaresIsReported(): void
	{
		$root = $this->rootWithMutated(
			self::VENDOR_CONTAINER,
			'public function addColor(',
			'public function addColour(',
		);

		$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

		self::assertCount(1, $drifts);
		self::assertStringContainsString('addColor()', $drifts[0]);
		self::assertStringContainsString(VendorCatalogFreshness::CATALOG_FIX_HINT, $drifts[0]);
	}

	/** A vendor factory that stops declaring a control return type is reported. */
	public function testAVendorFactoryThatStopsReturningAControlIsReported(): void
	{
		$root = $this->rootWithMutated(
			self::VENDOR_CONTAINER,
			'~(public function addSelect\([^)]*\))\s*:\s*Controls\\\\SelectBox~',
			'$1',
			true,
		);

		$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

		self::assertCount(1, $drifts);
		self::assertStringContainsString('no declared return type', $drifts[0]);
	}

	public function testACatalogThatNoLongerDeclaresTheExpectedInterfaceIsReported(): void
	{
		$root = $this->rootWithMutated(
			VendorCatalogFreshness::CATALOG,
			'interface FormValueTypeCatalog',
			'interface FormValueTypeCatalogRenamed',
		);

		$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

		self::assertCount(1, $drifts);
		self::assertStringContainsString('declares no factory at all', $drifts[0]);
	}

	public function testARootWithoutTheGatedFilesReportsThemUnreadable(): void
	{
		$root = TempDirectory::path('forms-vendor-freshness');
		$this->throwawayRoots[] = $root;
		FileSystem::createDir($root);

		$drifts = (new VendorCatalogFreshness($root, $root))->drifts();

		self::assertCount(2, $drifts);
		self::assertStringContainsString('Cannot read ' . VendorCatalogFreshness::STUB, $drifts[0]);
		self::assertStringContainsString('Cannot read ' . VendorCatalogFreshness::CATALOG, $drifts[1]);
	}

	public function testAStubRedeclaringAClassVendorNoLongerDeclaresIsReported(): void
	{
		$root = $this->rootWithMutated(VendorCatalogFreshness::STUB, 'class TextArea', 'class TextAreaGone');

		$drifts = (new VendorCatalogFreshness($root, $root . '/' . self::PACKAGE_COPY))->drifts();

		self::assertCount(1, $drifts);
		self::assertStringContainsString('redeclares Nette\\Forms\\Controls\\TextAreaGone', $drifts[0]);
		self::assertStringContainsString(VendorCatalogFreshness::STUB_FIX_HINT, $drifts[0]);
	}

	/** A throwaway project root holding copies of everything the gate reads, one file mutated. */
	private function rootWithMutated(string $relativePath, string $search, string $replace, bool $regex = false): string
	{
		$real = __DIR__ . '/../../..';
		$root = TempDirectory::path('forms-vendor-freshness');
		$this->throwawayRoots[] = $root;

		$installed = InstalledVersions::getInstallPath(VendorCatalogFreshness::PACKAGE);
		self::assertNotNull($installed);
		FileSystem::copy($installed, $root . '/' . self::PACKAGE_COPY);

		foreach ([VendorCatalogFreshness::STUB, VendorCatalogFreshness::CATALOG] as $file) {
			FileSystem::copy($real . '/' . $file, $root . '/' . $file);
		}

		$source = FileSystem::read($root . '/' . $relativePath);
		$mutated = $regex
			? (string) preg_replace($search, $replace, $source, 1)
			: str_replace($search, $replace, $source);
		self::assertNotSame($source, $mutated, 'the mutation must actually apply');
		FileSystem::write($root . '/' . $relativePath, $mutated);

		return $root;
	}

}
