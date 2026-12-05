<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\IncludeContractChecker;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function getmypid;
use function sys_get_temp_dir;
use function uniqid;

// Unpacked arguments and arguments keyed by an expression provide what their type proves: the keys of a sealed array
// shape (all of a union's members for a certain name, some of them for a possible one) and a constant string key;
// anything else opens the set of names, which leaves a declared variable possibly missing. Items override each other
// in the order written, as in the array the tag compiles to on every Latte line.
final class IncludeUnpackedArgumentsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const PART = "{varType int \$a}\n{\$a}\n";

	private string $dir;

	private LatteUniverse $universe;

	private TemplateEdgeIndex $index;

	private CapturedOverlay $overlay;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/latte-unpacked-args-' . getmypid() . '-' . uniqid('', true);
		FileSystem::write($this->dir . '/part.latte', self::PART);
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testShapeKeysAreProvided(): void
	{
		self::assertSame([], $this->diagnostics("{varType array{a: int} \$args}\n{include 'part.latte', ...\$args}\n"));
	}

	public function testExpandCastUnpacksAsASpread(): void
	{
		self::assertSame(
			[],
			$this->diagnostics("{varType array{a: int} \$args}\n{include 'part.latte', (expand) \$args}\n"),
		);
	}

	public function testOptionalKeyIsPossiblyMissing(): void
	{
		self::assertSame(
			[
				"2 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. ' that might not be provided. | This include unpacks $args (array{a?: int}), which might not have the'
				. " key 'a', and it has no default.",
			],
			$this->diagnostics("{varType array{a?: int} \$args}\n{include 'part.latte', ...\$args}\n"),
		);
	}

	public function testGeneralArrayOpensTheSet(): void
	{
		self::assertSame(
			[
				"2 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. ' that might not be provided. | This include unpacks $args (array<string, int>), whose keys are not'
				. ' known, and it has no default.',
			],
			$this->diagnostics("{varType array<string, int> \$args}\n{include 'part.latte', ...\$args}\n"),
		);
	}

	public function testUntypedVariableOpensTheSet(): void
	{
		self::assertSame(
			[
				"1 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. ' that might not be provided. | This include unpacks $args (mixed), whose keys are not known, and it has'
				. ' no default.',
			],
			$this->diagnostics("{include 'part.latte', ...\$args}\n"),
		);
	}

	public function testUnionOfShapesProvidesPerKey(): void
	{
		FileSystem::write($this->dir . '/part.latte', "{varType int \$a}\n{varType string \$b}\n{\$a}{\$b}\n");

		self::assertSame(
			[
				"2 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$b"
				. ' (string) that might not be provided. | This include unpacks $args (array{a: int}|array{a: int, b:'
				. " string}), which might not have the key 'b', and it has no default.",
			],
			$this->diagnostics(
				"{varType array{a: int}|array{a: int, b: string} \$args}\n{include 'part.latte', ...\$args}\n",
			),
		);
	}

	public function testShapeValueTypeIsChecked(): void
	{
		self::assertSame(
			[
				'2 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match declared type int'
				. " in 'part.latte'.",
			],
			$this->diagnostics("{varType array{a: string} \$args}\n{include 'part.latte', ...\$args}\n"),
		);
	}

	public function testLaterItemOverridesEarlierOne(): void
	{
		self::assertSame(
			[],
			$this->diagnostics("{varType array{a: int} \$args}\n{include 'part.latte', a: 'x', ...\$args}\n"),
		);
		self::assertSame(
			[
				'2 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match declared type int'
				. " in 'part.latte'.",
			],
			$this->diagnostics("{varType array{a: int} \$args}\n{include 'part.latte', ...\$args, a: 'x'}\n"),
		);
	}

	public function testOptionalKeyAfterWrittenArgumentWidensItsType(): void
	{
		self::assertSame(
			[],
			$this->diagnostics("{varType array{a?: string} \$args}\n{include 'part.latte', a: 1, ...\$args}\n"),
		);
	}

	public function testOpenSpreadAfterWrittenArgumentLeavesItProvidedWithUnknownType(): void
	{
		self::assertSame(
			[],
			$this->diagnostics("{varType array<string, mixed> \$args}\n{include 'part.latte', a: 'x', ...\$args}\n"),
		);
	}

	public function testConstantStringKey(): void
	{
		self::assertSame([], $this->diagnostics("{include 'part.latte', 'a' => 1}\n"));
	}

	public function testKeyExpressionOfConstantStringTypeIsThatName(): void
	{
		self::assertSame([], $this->diagnostics("{include 'part.latte', (\$k = 'a') => 1}\n"));
		self::assertSame(
			[
				'1 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match declared type int'
				. " in 'part.latte'.",
			],
			$this->diagnostics("{include 'part.latte', (\$k = 'a') => 'x'}\n"),
		);
	}

	public function testKeyExpressionOfUnknownValueOpensTheSet(): void
	{
		self::assertSame(
			[
				"1 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. ' that might not be provided. | This include names a key by ($k = strtolower(\'A\')), whose value is not'
				. ' known, and it has no default.',
			],
			$this->diagnostics("{include 'part.latte', (\$k = strtolower('A')) => 1}\n"),
		);
	}

	public function testLiteralArrayProvidesItsKeys(): void
	{
		self::assertSame([], $this->diagnostics("{include 'part.latte', ...['a' => 1]}\n"));
		self::assertSame(
			[
				'1 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match declared type int'
				. " in 'part.latte'.",
			],
			$this->diagnostics("{include 'part.latte', ...['a' => 'x']}\n"),
		);
		self::assertSame(
			[
				"1 orisai.nette.latte.includeMissingVariable Include target 'part.latte' requires variable \$a (int) that"
				. ' is not provided and has no default.',
			],
			$this->diagnostics("{include 'part.latte', ...['b' => 1]}\n"),
		);
	}

	public function testLiteralArrayOnSomePathsProvidesPossibly(): void
	{
		self::assertSame(
			[
				"2 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. " that might not be provided. | This include unpacks {$this->spread()}\$n ? ['a' => 1] : [] (array{'a': int}|array{}), which might"
				. " not have the key 'a', and it has no default.",
			],
			$this->diagnostics("{varType int \$n}\n{include 'part.latte', ...\$n ? ['a' => 1] : []}\n"),
		);
	}

	public function testLiteralArrayReadingACallOpensTheSet(): void
	{
		self::assertSame(
			[
				"1 orisai.nette.latte.includePossiblyMissingVariable Include target 'part.latte' requires variable \$a (int)"
				. " that might not be provided. | This include unpacks {$this->spread()}array_merge(['a' => 1]) (mixed), whose keys are not known,"
				. ' and it has no default.',
			],
			$this->diagnostics("{include 'part.latte', ...array_merge(['a' => 1])}\n"),
		);
	}

	public function testBlockParametersTakeShapeKeys(): void
	{
		self::assertSame(
			[],
			$this->diagnostics(
				"{varType array{a: int} \$args}\n{define blk, int \$a}{\$a}{/define}\n{include blk, ...\$args}\n",
			),
		);
		self::assertSame(
			[
				"3 orisai.nette.latte.includePossiblyMissingVariable Include target 'page.latte#blk' requires variable \$a"
				. ' (int) that might not be provided. | This include unpacks $args (array<string, int>), whose keys are not'
				. ' known, and it has no default.',
			],
			$this->diagnostics(
				"{varType array<string, int> \$args}\n{define blk, int \$a}{\$a}{/define}\n{include blk, ...\$args}\n",
			),
		);
	}

	public function testTargetReadsShapeKeysAndPossibleOnes(): void
	{
		FileSystem::write($this->dir . '/part.latte', "{\$a}{\$b}\n");
		FileSystem::write(
			$this->dir . '/page.latte',
			"{varType array{a: int, b?: string} \$args}\n{include 'part.latte', ...\$args}\n",
		);

		$contexts = $this->resolver()->contextsFor('part.latte');

		self::assertCount(1, $contexts);
		self::assertSame(
			['a' => 'int', 'args' => 'array{a: int, b?: string}', 'b' => 'string'],
			$contexts[0]->getVars(),
		);
		self::assertSame(
			[
				'b' => "the {include} in 'page.latte' on line 2 unpacks \$args (array{a: int, b?: string}), which might not"
					. " have the key 'b'",
			],
			$contexts[0]->getMaybe(),
		);
		self::assertNull($contexts[0]->getOpen());
	}

	public function testOpenArgumentsLeaveTheTargetsVariablesOpen(): void
	{
		FileSystem::write($this->dir . '/part.latte', "{\$a}\n");
		FileSystem::write(
			$this->dir . '/page.latte',
			"{varType array<string, int> \$args}\n{varType int \$n}\n{include 'part.latte', ...\$args}\n",
		);

		$contexts = $this->resolver()->contextsFor('part.latte');

		self::assertCount(1, $contexts);
		self::assertSame(['args' => 'mixed', 'n' => 'mixed'], $contexts[0]->getVars());
		self::assertSame(
			"the {include} in 'page.latte' on line 3 unpacks \$args (array<string, int>), whose keys are not known, so the"
				. ' variables of this template are not known completely',
			$contexts[0]->getOpen(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function diagnostics(string $page): array
	{
		FileSystem::write($this->dir . '/page.latte', $page);
		$resolver = $this->resolver();
		$checker = new IncludeContractChecker(
			$this->index,
			$this->universe,
			$resolver,
			self::getContainer()->getByType(TypeStringResolver::class),
			$this->overlay,
		);

		return array_map(
			static fn (Diagnostic $d): string => $d->getLatteLine() . ' ' . $d->getIdentifier() . ' ' . $d->getMessage()
				. ($d->getTip() !== null ? ' | ' . $d->getTip() : ''),
			$checker->check('page.latte', $resolver->contextsFor('page.latte')),
		);
	}

	private function spread(): string
	{
		return InstalledVersionsGuard::latteMajor() === 2 ? '' : '...';
	}

	private function resolver(): ContextResolver
	{
		$this->universe = new LatteUniverse([$this->dir], $this->dir);
		$this->index = new TemplateEdgeIndex($this->universe, TestAdapter::accessor());
		$this->overlay = new CapturedOverlay(new SiteScopeStore($this->dir . '/__absent_sitescope_store__'), true);

		return new ContextResolver($this->index, $this->universe, $this->overlay);
	}

}
