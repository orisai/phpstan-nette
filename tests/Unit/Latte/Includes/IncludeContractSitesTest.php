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
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;

/** The include contract of a site: its target, the variables its context and arguments provide, their defaults. */
final class IncludeContractSitesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('latte-include-contract-sites');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testATargetThatIsNotATemplateIsUnknown(): void
	{
		FileSystem::write($this->dir . '/part.txt', "text\n");

		self::assertSame(
			["1 orisai.nette.latte.unknownInclude Include target 'part.txt' exists but is not a .latte file."],
			$this->diagnostics(['page.latte' => "{include 'part.txt'}\n"]),
		);
	}

	public function testADotSegmentOfATargetResolvesToTheSameTemplate(): void
	{
		self::assertSame(
			[],
			$this->diagnostics([
				'part.latte' => "part\n",
				'page.latte' => "{include './part.latte'}\n{include 'sub//../part.latte'}\n",
			]),
		);
	}

	public function testABlockOfAFileWhoseLayoutIsMissingIsLookedUpInTheFile(): void
	{
		self::assertSame(
			[],
			$this->diagnostics([
				'part.latte' => "{layout 'missing.latte'}\n{block item}x{/block}\n",
				'page.latte' => "{include item from 'part.latte'}\n",
			]),
		);
	}

	public function testAnUnmatchedNamedArgumentOfAnOwnParamBlockLeavesTheAmbientValue(): void
	{
		self::assertSame(
			[],
			$this->diagnostics([
				'parent.latte' => "{varType string \$extra}\n{include 'page.latte'}\n",
				'target.latte' => "{define greet, string \$label}\n{varType string \$extra}\n{\$label}{\$extra}\n{/define}\n",
				'page.latte' => "{import 'target.latte'}\n{include greet, label: 'hi', extra: 1}\n",
			]),
		);
	}

	public function testADefaultCoversAVariableOnlySomeContextsProvide(): void
	{
		self::assertSame(
			[],
			$this->diagnostics([
				'parent-a.latte' => "{include 'page.latte', a: 1}\n",
				'parent-b.latte' => "{include 'page.latte'}\n",
				'part.latte' => "{varType int \$a}\n{default \$a = 1}\n{\$a}\n",
				'page.latte' => "{include 'part.latte'}\n",
			]),
		);
	}

	public function testADefaultCoversAVariableTheArgumentsProvideOnSomeValuesOnly(): void
	{
		self::assertSame(
			[],
			$this->diagnostics([
				'part.latte' => "{varType int \$a}\n{default \$a = 1}\n{\$a}\n",
				'page.latte' => "{varType array{a?: int} \$args}\n{include 'part.latte', ...\$args}\n",
			]),
		);
	}

	/**
	 * @param array<string, string> $templates
	 * @return list<string>
	 */
	private function diagnostics(array $templates): array
	{
		foreach ($templates as $rel => $source) {
			FileSystem::write($this->dir . '/' . $rel, $source);
		}

		$universe = new LatteUniverse([$this->dir], $this->dir);
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$overlay = new CapturedOverlay(new SiteScopeStore($this->dir . '/__absent_sitescope_store__'), true);
		$resolver = new ContextResolver($index, $universe, $overlay);
		$checker = new IncludeContractChecker(
			$index,
			$universe,
			$resolver,
			self::getContainer()->getByType(TypeStringResolver::class),
			$overlay,
		);

		return array_map(
			static fn (Diagnostic $d): string => $d->getLatteLine() . ' ' . $d->getIdentifier() . ' ' . $d->getMessage()
				. ($d->getTip() !== null ? ' | ' . $d->getTip() : ''),
			$checker->check('page.latte', $resolver->outgoingContextFor('page.latte')),
		);
	}

}
