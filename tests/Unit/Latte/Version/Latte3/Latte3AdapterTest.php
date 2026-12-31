<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version\Latte3;

use Latte\Essential\Filters;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\AdapterCollaborators;
use OriPhpstan\Nette\Latte\Version\Latte2\DeclarationScanner;
use OriPhpstan\Nette\Latte\Version\Latte3\Latte3Adapter;
use OriPhpstan\Nette\Latte\Version\Latte3\Latte3Compiler;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function gc_collect_cycles;
use function gc_disable;
use function gc_enable;
use function implode;
use function memory_get_usage;
use function preg_match;

/**
 * @group latte3
 */
final class Latte3AdapterTest extends BaseTestCase
{

	public function testTheInstalledLatte3GetsThisAdapter(): void
	{
		$adapter = TestAdapter::create();

		self::assertInstanceOf(Latte3Adapter::class, $adapter);
		self::assertSame(InstalledVersionsGuard::latteLine(), $adapter->family()->latteLine);
		self::assertSame(TestAdapter::factory()->family()->id(), $adapter->family()->id());
	}

	public function testCompileYieldsTheCodeAndTheFactsOfOneParse(): void
	{
		$source = "{templateType Foo}\n{parameters string \$name, int \$age = 18}\n{varType bool \$show}\n{if \$show}{\$name}{/if}\n{varType string \$mid}\n";
		$adapter = $this->adapter();

		$compiled = $adapter->compile($source, 'LatteTpl_facts', 'a.latte');

		self::assertNotNull($compiled->getResult()->getPhpSource());
		self::assertSame('LatteTpl_facts', $compiled->getResult()->getClassName());
		$declarations = $compiled->getFacts()->getDeclarations();
		self::assertSame('Foo', $declarations->getTemplateTypeClass());
		self::assertSame(1, $declarations->getTemplateTypeLine());
		self::assertSame(['show' => 'bool'], $declarations->getHeaderVarTypes());
		self::assertSame(['show' => 3], $declarations->getHeaderVarTypeLines());
		self::assertSame([['mid', 'string', 5]], $declarations->getMidFileVarTypes());
		self::assertSame([['string', 'name', null, 2], ['int', 'age', '18', 2]], $declarations->getParameters());
		self::assertSame([], $declarations->getTypedVars());
		self::assertSame([], $declarations->getDefineParams());
		[$placement] = $declarations->getVarTypePlacements();
		self::assertSame('mid', $placement->getName());
		self::assertNull($placement->getAnchorKind());
		self::assertSame('the end of the template', $placement->getAnchorLabel());
		self::assertTrue($placement->isNeverAssigned());
		$templateFacts = $compiled->getFacts()->getTemplateFacts();
		self::assertSame([], $templateFacts->getIncludeSites());
		self::assertSame(
			[
				1 => [['name' => 'templateType', 'column' => 1]],
				2 => [['name' => 'parameters', 'column' => 1]],
				3 => [['name' => 'varType', 'column' => 1]],
				4 => [['name' => 'if', 'column' => 1]],
				5 => [['name' => 'varType', 'column' => 1]],
			],
			$templateFacts->getLineMacros(),
		);
		self::assertSame([], $compiled->getFacts()->getFormSites());

		self::assertEquals($declarations, $adapter->extractFacts($source, 'a.latte')->getDeclarations());
		self::assertEquals($templateFacts, $adapter->extractFacts($source, 'a.latte')->getTemplateFacts());
	}

	public function testFailedParseStillYieldsEmptyFacts(): void
	{
		$compiled = $this->adapter()->compile("{varType int \$a}\n{if}\n", 'LatteTpl_failed', 'a.latte');

		self::assertNull($compiled->getResult()->getPhpSource());
		self::assertSame('orisai.nette.latte.parseError', $compiled->getResult()->getDiagnostics()[0]->getIdentifier());
		self::assertNull($compiled->getFacts()->getDeclarations()->getParameters());
		self::assertSame([], $compiled->getFacts()->getDeclarations()->getHeaderVarTypes());
	}

	public function testLineMarkerPatternFollowsTheInstalledLine(): void
	{
		$pattern = TestAdapter::create()->lineMarkerPattern();
		$code = $this->adapter()->compile("a\n{\$x}\n", 'LatteTpl_marker', 'a.latte')->getResult()->getPhpSource();
		self::assertNotNull($code);

		self::assertSame(1, preg_match($pattern, $code, $m));
		self::assertSame('2', $m['line']);
		self::assertSame(
			InstalledVersionsGuard::latteLine() === '3.0'
				? ShapeFamily::LINE_MARKER_PATTERN_LINE
				: ShapeFamily::LINE_MARKER_PATTERN_POS,
			$pattern,
		);
	}

	public function testDefaultCallablesAreTheCompileEnginesFiltersAndFunctions(): void
	{
		$defaults = $this->adapter()->defaultCallables();
		$filters = $defaults->getFilters();
		$functions = $defaults->getFunctions();

		// CoreExtension, plus the bridges the compile engine carries: UIExtension's |modifyDate and
		// the translator's |translate; UIExtension's presenter-only functions as stand-ins.
		self::assertArrayHasKey('upper', $filters);
		self::assertArrayHasKey('checkUrl', $filters);
		self::assertArrayHasKey('modifyDate', $filters);
		self::assertArrayHasKey('translate', $filters);
		self::assertArrayHasKey('clamp', $functions);
		self::assertArrayHasKey('hasBlock', $functions);
		self::assertSame([Helpers::class, 'presenterIsLinkCurrent'], $functions['isLinkCurrent'] ?? null);
		self::assertSame([Helpers::class, 'presenterIsModuleCurrent'], $functions['isModuleCurrent'] ?? null);
		self::assertSame([Helpers::class, 'hasBlock'], $defaults->functionFallback('hasblock'));
		self::assertSame([Helpers::class, 'limit'], $defaults->filterFallback('limit'));
		self::assertSame([Filters::class, 'upper'], $defaults->filterFallback('upper'));
		self::assertSame([Filters::class, 'firstLower'], $defaults->filterFallback('firstlower'));
		self::assertSame([Strings::class, 'webalize'], $defaults->filterFallback('webalize'));
		self::assertNull($defaults->filterFallback('trim'));
	}

	public function testCreateIsTheFactorySeam(): void
	{
		$family = new ShapeFamily(ShapeFamily::LATTE_31, ShapeFamily::FORMS_PROVIDER);

		$adapter = Latte3Adapter::create($family, new AdapterCollaborators(new DeclarationScanner()));

		self::assertSame($family, $adapter->family());
		self::assertSame(ShapeFamily::LINE_MARKER_PATTERN_POS, $adapter->lineMarkerPattern());
		self::assertSame(
			ShapeFamily::LINE_MARKER_PATTERN_LINE,
			(new Latte3Adapter(
				new Latte3Compiler(),
				new ShapeFamily(ShapeFamily::LATTE_30, ShapeFamily::FORMS_ITEM),
			))->lineMarkerPattern(),
		);
	}

	public function testParsesDoNotPileUpWithTheCycleCollectorDisabled(): void
	{
		$adapter = $this->adapter();
		$source = "{block content}\n{foreach \$items as \$item}<p n:if=\"\$item\">{\$item|upper}</p>{/foreach}\n{/block}\n";

		gc_collect_cycles();
		gc_disable();
		try {
			$before = memory_get_usage();
			for ($i = 0; $i < 400; $i++) {
				$adapter->compile($source, 'LatteTpl_gc', 'a.latte');
				$adapter->extractFacts($source, $i . '.latte');
			}

			$grown = memory_get_usage() - $before;
		} finally {
			gc_enable();
		}

		self::assertLessThan(96 * 1024 * 1024, $grown);
	}

	/** Three readers ask for the facts of a template: its includes, its declarations and its forms. */
	public function testTheFactsOfATemplateAreReadFromOneParse(): void
	{
		$adapter = $this->adapter();
		$compiled = $adapter->compile('{block a}{/block}', 'LatteTpl_a', 'a.latte')->getFacts();

		$facts = $adapter->extractFacts('{block a}{/block}', 'a.latte');
		self::assertSame($compiled, $facts);
		self::assertSame($facts, $adapter->compile('{block a}{/block}', 'LatteTpl_a', 'a.latte')->getFacts());
		self::assertNotSame($facts, $adapter->extractFacts('{block a}{/block}', 'b.latte'));
		self::assertNotSame($facts, $adapter->extractFacts('{block b}{/block}', 'a.latte'));

		for ($i = 0; $i < 512; $i++) {
			$adapter->extractFacts('', $i . '.latte');
		}

		self::assertNotSame($facts, $adapter->extractFacts('{block a}{/block}', 'a.latte'));
	}

	/**
	 * nette/forms 3.3: {form scope x} inside a form is the enclosing form's container x, at the top level the component
	 * x.
	 */
	public function testANestedFormScopeIsAContainerOfTheEnclosingForm(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/forms', '^3.3');
		$source = "{form user}{input name}{form scope address}{input street}{/form}{/form}\n{form scope other}{input x}{/form}\n";

		$sites = [];
		foreach ($this->adapter()->extractFacts($source, 'a.latte')->getFormSites() as $site) {
			$references = [];
			foreach ($site->getReferences() as $reference) {
				$references[] = $reference->getKind() . ' ' . implode(
					'-',
					[...$reference->getContainerPath(), (string) $reference->getName()],
				);
			}

			$sites[] = [$site->getFormName(), $references];
		}

		self::assertSame(
			[
				['user', ['input name', 'container address', 'input address-street']],
				['other', ['input x']],
			],
			$sites,
		);
	}

	private function adapter(): Latte3Adapter
	{
		return new Latte3Adapter(new Latte3Compiler(), TestAdapter::factory()->family());
	}

}
