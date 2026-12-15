<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version\Latte3;

use OriPhpstan\Nette\Latte\Declarations\VarTypePlacement;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Version\Latte3\Latte3Adapter;
use OriPhpstan\Nette\Latte\Version\Latte3\Latte3Compiler;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_map;

/**
 * The declaration, include and compile facts of the Latte 3 adapter for the less common template shapes.
 *
 * @group latte3
 */
final class Latte3FactsEdgeCasesTest extends BaseTestCase
{

	/** A self-closing {snippet} opens no body. */
	public function testAMidFileVarTypeIsAnchoredAtTheNextTagElementOrText(): void
	{
		self::assertSame(
			[['x', null, null, '<div>', null, 1, true, false]],
			$this->placements('{snippet s /}{block a}{if 1}{varType string $x}<div>x</div>{/if}{/block}'),
		);
		self::assertSame(
			[
				['x', null, null, 'template output', null, 2, true, false],
				['y', null, null, 'template output', null, 2, true, false],
			],
			$this->placements("{block a}{if 1}{varType string \$x}\n{varType int \$y}text{/if}{/block}"),
		);
		self::assertSame(
			[['x', null, null, '{/if}', null, 1, true, false]],
			$this->placements('{block a}{if 1}{varType string $x}{/if}{/block}'),
		);
		self::assertSame(
			[['x', VarTypePlacement::ANCHOR_CAPTURE, 1, '{capture}', ['x'], 1, false, false]],
			$this->placements('{block a}{if 1}{varType string $x}{capture $x}a{/capture}{/if}{/block}'),
		);
		self::assertSame(
			[['x', VarTypePlacement::ANCHOR_FOREACH, 1, '<p>', ['x'], 1, false, false]],
			$this->placements('{block a}{if 1}{varType string $x}<p n:foreach="[1] as $x">a</p>{/if}{/block}'),
		);
		self::assertSame(
			[['x', VarTypePlacement::ANCHOR_ASSIGN, 1, '{do}', null, 1, false, false]],
			$this->placements('{block a}{if 1}{varType string $x}{do $x += 1}{/if}{/block}'),
		);
	}

	/** A parameter, an n:foreach binding, an opaque {do} and an earlier {var} all bind the name before the tag. */
	public function testANameBoundEarlierIsKnownBeforeTheTag(): void
	{
		$source = '{parameters string $h}<p n:foreach="[1] as $e">a</p><div></div>{do $d += 1}{var $v = 1}'
			. '{block a}{if 1}{varType string $h}{var $z = 1}{varType string $e}{var $z = 1}'
			. '{varType string $d}{var $z = 1}{varType string $v}{var $z = 1}{/if}{/block}';

		self::assertSame(
			[
				['h', VarTypePlacement::ANCHOR_ASSIGN, 1, '{var}', ['z'], 1, false, true],
				['e', VarTypePlacement::ANCHOR_ASSIGN, 1, '{var}', ['z'], 1, false, true],
				['d', VarTypePlacement::ANCHOR_ASSIGN, 1, '{var}', ['z'], 1, false, true],
				['v', VarTypePlacement::ANCHOR_ASSIGN, 1, '{var}', ['z'], 1, false, true],
			],
			$this->placements($source),
		);
	}

	/** An n:foreach binding is an assignment; an assignment of no readable name leaves every name possibly assigned. */
	public function testNeverAssignedReadsEveryAssignmentOfTheTemplate(): void
	{
		self::assertSame(
			[['q', null, null, '{/if}', null, 1, false, false]],
			$this->placements('<p n:foreach="[1] as $q">a</p>{block a}{if 1}{varType string $q}{/if}{/block}'),
		);
		self::assertSame(
			[['q', null, null, '{/if}', null, 1, false, false]],
			$this->placements('{do $a->b = 1}{block a}{if 1}{varType string $q}{/if}{/block}'),
		);
	}

	public function testDeclarationsWithoutATypeOrAValue(): void
	{
		$declarations = $this->adapter()
			->extractFacts("{varType \$x}\n{define row, \$value, int \$n}{/define}\n", 'a.latte')
			->getDeclarations();

		self::assertSame([], $declarations->getHeaderVarTypes());
		self::assertSame([], $declarations->getMidFileVarTypes());
		self::assertSame(['row' => [[null, 'value'], ['int', 'n']]], $declarations->getDefineParams());

		$facts = $this->adapter()
			->extractFacts("{var \$y}{var \$o->p = 1}{var \$f = 1.5}{default \$z}\n", 'a.latte')
			->getTemplateFacts();

		self::assertSame(['f' => 'float'], $facts->getTopLevelVars());
		self::assertSame(['z'], $facts->getTopLevelDefaults());
	}

	public function testLayoutModesAndIncludeBlockSites(): void
	{
		self::assertSame(
			'none',
			$this->adapter()->extractFacts("{extends none}\n", 'a.latte')->getTemplateFacts()->getLayoutMode(),
		);
		$auto = $this->adapter()->extractFacts("{layout auto}\n", 'a.latte')->getTemplateFacts();
		self::assertSame('auto', $auto->getLayoutMode());
		self::assertSame([], $auto->getIncludeSites());

		self::assertSame(
			[
				['includeblock', IncludeTarget::KIND_STATIC_FILE, 'x.latte', 'a: 1'],
				['include', IncludeTarget::KIND_STATIC_FILE, 'y.latte', ''],
			],
			array_map(
				static fn (IncludeTarget $site): array => [
					$site->getTag(),
					$site->getKind(),
					$site->getRawTarget(),
					$site->getArgsSource(),
				],
				$this->adapter()
					->extractFacts("{include 'x.latte' with blocks, a: 1}{include 'y.latte' |upper}\n", 'a.latte')
					->getTemplateFacts()
					->getIncludeSites(),
			),
		);
	}

	public function testTemplatesLatteRejectsFailTheCompile(): void
	{
		self::assertSame(
			[1, '{parameters} is allowed only in template header (on line 1 at column 6)'],
			$this->failure('text {parameters $a}'),
		);
		self::assertSame([1, 'Unexpected end in {var} (on line 1 at column 7)'], $this->failure('{var 1}'));
		self::assertSame([1, 'Forbidden variable $GLOBALS (on line 1 at column 2)'], $this->failure('{$GLOBALS}'));
	}

	public function testUnknownTagsPastTheRetryLimitFailTheCompile(): void
	{
		$source = '';
		for ($i = 1; $i <= 21; $i++) {
			$source .= '{unknown' . $i . '}';
		}

		self::assertSame([1, 'Too many unknown macros.'], $this->failure($source));
	}

	/**
	 * @return array{int, string}
	 */
	private function failure(string $source): array
	{
		$result = $this->adapter()->compile($source, 'LatteTpl_edge', 'a.latte')->getResult();
		self::assertNull($result->getPhpSource());
		[$diagnostic] = $result->getDiagnostics();
		self::assertSame('orisai.nette.latte.parseError', $diagnostic->getIdentifier());

		return [$diagnostic->getLatteLine(), $diagnostic->getMessage()];
	}

	/**
	 * @return list<array{string, string|null, int|null, string, list<string>|null, int, bool, bool}>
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
				$placement->getRunSize(),
				$placement->isNeverAssigned(),
				$placement->isKnownBeforeTag(),
			],
			$this->adapter()->extractFacts($source, 'a.latte')->getDeclarations()->getVarTypePlacements(),
		);
	}

	private function adapter(): Latte3Adapter
	{
		return new Latte3Adapter(new Latte3Compiler(), TestAdapter::factory()->family());
	}

}
