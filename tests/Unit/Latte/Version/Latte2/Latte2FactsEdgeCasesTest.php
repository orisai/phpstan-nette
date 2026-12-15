<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version\Latte2;

use Latte\Engine;
use OriPhpstan\Nette\Latte\Declarations\VarTypePlacement;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Version\Latte2\DeclarationScanner;
use OriPhpstan\Nette\Latte\Version\Latte2\FormSiteScanner;
use OriPhpstan\Nette\Latte\Version\Latte2\Latte2Adapter;
use OriPhpstan\Nette\Latte\Version\Latte2\Latte2EngineReader;
use OriPhpstan\Nette\Latte\Version\Latte2\LatteCompiler;
use OriPhpstan\Nette\Latte\Version\Latte2\TemplateFactExtractor;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapter;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;

/**
 * The declaration, include, form and compile facts of the Latte 2 adapter for the less common template shapes.
 *
 * @group latte2
 */
final class Latte2FactsEdgeCasesTest extends BaseTestCase
{

	/** An element the template ends inside of has no n:foreach. */
	public function testAnNForeachElementAnchorsAndBindsLikeAForeach(): void
	{
		self::assertSame(
			[['x', VarTypePlacement::ANCHOR_FOREACH, 1, '<p>', ['x'], false, false]],
			$this->placements('{block a}{if 1}{varType string $x}<p n:foreach="[1] as $x">a</p>{/if}{/block}'),
		);
		self::assertSame(
			[['e', VarTypePlacement::ANCHOR_ASSIGN, 1, '{var}', ['z'], false, true]],
			$this->placements(
				'<p n:foreach="[1] as $e">a</p>{block a}{if 1}{varType string $e}{var $z = 1}{/if}{/block}',
			),
		); self::assertSame(
			[['x', null, null, '<div>', null, true, false]],
			$this->placements('{block a}{if 1}{varType string $x}<div'),
		);
	}

	/** A bare variable name (no `$`) is bound but untyped; a {varType} without a type declares nothing. */
	public function testDeclarationsWithoutATypeOrADollar(): void
	{
		$declarations = (new DeclarationScanner())->scan(
			"{varType \$x}\n{block a}{if 1}{varType string \$y}{var y = 1}{/if}{/block}\n",
		);

		self::assertSame([], $declarations->getHeaderVarTypes());
		self::assertSame([['y', 'string', 2]], $declarations->getMidFileVarTypes());
		self::assertSame([], $declarations->getTypedVars());
		self::assertSame(
			[['y', VarTypePlacement::ANCHOR_ASSIGN, 2, '{var}', ['y'], false, false]],
			$this->placements("{varType \$x}\n{block a}{if 1}{varType string \$y}{var y = 1}{/if}{/block}\n"),
		);

		$facts = $this->adapter()
			->extractFacts("{var \$x = }{var y = 2}{default name = 1}\n{block a}{varType \$z}{/block}\n", 'a.latte')
			->getTemplateFacts();

		self::assertSame(['x' => 'mixed'], $facts->getTopLevelVars());
		self::assertSame(['name'], $facts->getTopLevelDefaults());
		self::assertSame([], $facts->getBlockDeclaredVars());
	}

	public function testIncludeTagsOfNoTargetAreNoSites(): void
	{
		self::assertSame(
			[],
			$this->adapter()
				->extractFacts("{include}{extends}{include block a from}\n", 'a.latte')
				->getTemplateFacts()
				->getIncludeSites(),
		);
	}

	/**
	 * A self-closing form opens no scope, a container of no name pattern drops the names below it, an n:ifset of another
	 * control guards nothing and a stray closing tag closes no element.
	 */
	public function testFormSitesOfUnusualStructure(): void
	{
		self::assertSame(
			[
				['f', []],
				['g', [[ControlReference::KIND_INPUT, 'a', [], false]]],
				['h', [[ControlReference::KIND_CONTAINER, null, [], false]]],
				['i', [[ControlReference::KIND_NAME_ATTR, 'a', [], false]]],
				['j', [[ControlReference::KIND_INPUT, 'a', [], false]]],
			],
			$this->formSites(
				"{form f /}{form g}{input a}{/form}\n"
				. "{form h}{formContainer foo()}{input a}{/formContainer}{/form}\n"
				. "{form i}<input n:name=\"a\" n:ifset=\"\$form['b']\">{/form}\n"
				. "{form j}<div><span>{input a}</div>{/form}\n",
			),
		);
	}

	public function testModifiersOfACacheTagFailTheCompile(): void
	{
		$result = $this->adapter()->compile("{cache|upper}x{/cache}\n", 'LatteTpl_cache', 'a.latte')->getResult();

		self::assertNull($result->getPhpSource());
		[$diagnostic] = $result->getDiagnostics();
		self::assertSame('orisai.nette.latte.parseError', $diagnostic->getIdentifier());
		self::assertSame('Modifiers are not allowed in {cache}', $diagnostic->getMessage());
	}

	public function testUnknownMacrosPastTheRetryLimitFailTheCompile(): void
	{
		$source = '';
		for ($i = 1; $i <= 21; $i++) {
			$source .= '{unknown' . $i . '}';
		}

		$result = $this->adapter()->compile($source, 'LatteTpl_unknown', 'a.latte')->getResult();

		self::assertNull($result->getPhpSource());
		[$diagnostic] = $result->getDiagnostics();
		self::assertSame('Too many unknown macros.', $diagnostic->getMessage());
	}

	/** A dynamic filter added by addFilter(null, ...) is no filter loader. */
	public function testABareDynamicFilterIsNoFilterLoader(): void
	{
		$engine = new Engine();
		$engine->addFilter(null, 'strtoupper');

		self::assertNull((new Latte2EngineReader())->read($engine)->getFilterLoaders());
	}

	/**
	 * @return list<array{string|null, list<array{string, string|null, list<string>, bool}>}>
	 */
	private function formSites(string $source): array
	{
		return array_map(
			static fn (FormSite $site): array => [
				$site->getFormName(),
				array_map(
					static fn (ControlReference $reference): array => [
						$reference->getKind(),
						$reference->getName(),
						$reference->getContainerPath(),
						$reference->isGuarded(),
					],
					$site->getReferences(),
				),
			],
			$this->adapter()->extractFacts($source, 'a.latte')->getFormSites(),
		);
	}

	/**
	 * @return list<array{string, string|null, int|null, string, list<string>|null, bool, bool}>
	 */
	private function placements(string $source): array
	{
		return array_map(
			static fn (VarTypePlacement $placement): array => [
				$placement->getName(),
				$placement->getAnchorKind(),
				$placement->getAnchorLine(),
				$placement->getAnchorLabel(),
				$placement->getBoundVariables(),
				$placement->isNeverAssigned(),
				$placement->isKnownBeforeTag(),
			],
			(new DeclarationScanner())->scan($source)->getVarTypePlacements(),
		);
	}

	private function adapter(): LatteVersionAdapter
	{
		return new Latte2Adapter(
			new LatteCompiler(),
			new DeclarationScanner(),
			new TemplateFactExtractor(),
			new FormSiteScanner(),
		);
	}

}
