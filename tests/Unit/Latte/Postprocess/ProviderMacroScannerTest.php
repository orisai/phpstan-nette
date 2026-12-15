<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Postprocess\ProviderMacroScanner;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\Latte2\DeclarationScanner;
use OriPhpstan\Nette\Latte\Version\Latte2\LatteCompiler;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\PipelineFactory;
use function array_column;

/**
 * Pins which compiled shapes ProviderMacroScanner recognizes, detection only.
 *
 * @group latte2
 */
final class ProviderMacroScannerTest extends BaseTestCase
{

	public function testStaticControlNameIsDetected(): void
	{
		$sites = $this->sitesFor("{control foo}\n");

		self::assertSame([ProviderMacroScanner::MACRO_CONTROL], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_UI_CONTROL], array_column($sites, 'provider'));
		self::assertSame(1, $sites[0]['line']);
	}

	/**
	 * {control $var} collapses into the same Helpers::component() as the static-name shape and is detected the same
	 * way.
	 */
	public function testDynamicControlNameIsAlsoDetected(): void
	{
		$sites = $this->sitesFor("{varType string \$foo}\n{control \$foo}\n");

		self::assertSame([ProviderMacroScanner::MACRO_CONTROL], array_column($sites, 'macro'));
	}

	public function testLinkMacroIsDetected(): void
	{
		$sites = $this->sitesFor("{link Homepage:default}\n");

		self::assertSame([ProviderMacroScanner::MACRO_LINK], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_UI_CONTROL], array_column($sites, 'provider'));
	}

	public function testNHrefAttributeIsDetected(): void
	{
		$sites = $this->sitesFor("<a n:href=\"Homepage:default\">x</a>\n");

		self::assertSame([ProviderMacroScanner::MACRO_LINK], array_column($sites, 'macro'));
	}

	public function testPlinkMacroIsDetected(): void
	{
		$sites = $this->sitesFor("{plink Homepage:default}\n");

		self::assertSame([ProviderMacroScanner::MACRO_PLINK], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_UI_PRESENTER], array_column($sites, 'provider'));
	}

	public function testIfCurrentWithDestinationIsDetected(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '<3.3');
		$sites = $this->sitesFor("{ifCurrent Homepage:default}yes{/ifCurrent}\n");

		self::assertSame([ProviderMacroScanner::MACRO_IF_CURRENT], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_UI_PRESENTER], array_column($sites, 'provider'));
	}

	public function testBareIfCurrentIsDetected(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '<3.3');
		$sites = $this->sitesFor("{ifCurrent}yes{/ifCurrent}\n");

		self::assertSame([ProviderMacroScanner::MACRO_IF_CURRENT], array_column($sites, 'macro'));
	}

	public function testStringFormIsDetected(): void
	{
		$sites = $this->sitesFor("{form myForm}{/form}\n");

		self::assertSame([ProviderMacroScanner::MACRO_FORM], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_UI_CONTROL], array_column($sites, 'provider'));
		self::assertSame(1, $sites[0]['line']);
	}

	/** {form $var} compiles to an is_object() choice, so the object shape is never detected as a name lookup. */
	public function testObjectVariableFormIsNotDetected(): void
	{
		$sites = $this->sitesFor(
			"{varType Nette\\Application\\UI\\Form \$myForm}\n{form \$myForm}{/form}\n",
		);

		self::assertSame([], $sites);
	}

	public function testSnippetIsDetected(): void
	{
		$sites = $this->sitesFor("{snippet foo}bar{/snippet}\n");

		self::assertSame([ProviderMacroScanner::MACRO_SNIPPET], array_column($sites, 'macro'));
		self::assertSame([ProviderMacroScanner::PROVIDER_SNIPPET_DRIVER], array_column($sites, 'provider'));
	}

	public function testNSnippetAttributeIsDetected(): void
	{
		$sites = $this->sitesFor("<div n:snippet=\"foo\">bar</div>\n");

		self::assertSame([ProviderMacroScanner::MACRO_SNIPPET], array_column($sites, 'macro'));
	}

	public function testSnippetAreaIsDetected(): void
	{
		$sites = $this->sitesFor("{snippetArea foo}{snippet bar}baz{/snippet}{/snippetArea}\n");

		self::assertSame(
			[ProviderMacroScanner::MACRO_SNIPPET, ProviderMacroScanner::MACRO_SNIPPET],
			array_column($sites, 'macro'),
		);
	}

	public function testPlainTemplateHasNoSites(): void
	{
		self::assertSame([], $this->sitesFor("<p>{\$x}</p>\n"));
	}

	/** With the provider scan disabled both the {control} and the {form} walks are skipped. */
	public function testSitesAreEmptyWhenProviderScanIsDisabled(): void
	{
		$sites = $this->sitesFor("{control foo}\n{form myForm}{/form}\n", false);

		self::assertSame([], $sites);
	}

	public function testMethodCallOfADynamicNameIsNoSite(): void
	{
		$call = new MethodCall(new Variable('control'), new Variable('method'));

		self::assertSame([], (new ProviderMacroScanner())->scanRaw([new Expression($call)]));
	}

	/** A rebuilt form call carries no line of its own; its retained argument does, else the line stays unknown. */
	public function testRebuiltFormCallTakesTheLineOfItsArgument(): void
	{
		$withArgument = new StaticCall(new FullyQualified(Helpers::class), 'form', [
			new Arg(new String_('myForm', ['startLine' => 7])),
		]);
		$withoutArgument = new StaticCall(new FullyQualified(Helpers::class), 'form');

		self::assertSame(
			[7, -1],
			array_column(
				(new ProviderMacroScanner())->scanForms(
					[new Expression($withArgument), new Expression($withoutArgument)],
				),
				'line',
			),
		);
	}

	/**
	 * @return list<array{macro: string, provider: string, line: int}>
	 */
	private function sitesFor(string $latte, bool $providerScanEnabled = true): array
	{
		$compiled = (new LatteCompiler())->compile($latte, 'LatteTpl_test');
		$declarations = (new DeclarationScanner())->scan($latte);
		$pipeline = PipelineFactory::create(null, null, true, null, $providerScanEnabled);
		$pipeline->process($compiled, $declarations);

		return $pipeline->getProviderMacroSites();
	}

}
