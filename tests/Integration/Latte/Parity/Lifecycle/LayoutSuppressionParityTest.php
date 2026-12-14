<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Nette\Application\Response;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Template;
use function ob_get_clean;
use function ob_start;
use function trim;

/**
 * The rules TemplateEdgeIndex applies to attaching a discovery layout record to a rendered template, against real Latte
 * and nette/application.
 */
final class LayoutSuppressionParityTest extends LifecycleParityTestCase
{

	public function testTemplateWithoutOwnLayoutConsultsTheLayoutFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutblock']));

		self::assertSame(
			['findLayoutTemplateFile(view=layoutblock)'],
			$presenter->layoutLookups,
			'a template declaring no {layout}/{extends} of its own still lets UIRuntime::initialize()'
				. ' run the presenter-side auto-layout walk',
		);
		self::assertSame('LAYOUT[block-body]', $output);
	}

	/**
	 * {define} registers a block under its own name like {block}, which satisfies the block-set condition of
	 * UIRuntime::initialize().
	 */
	public function testDefineOnlyTemplateStillConsultsTheLayoutFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutdefine']));

		self::assertSame(['findLayoutTemplateFile(view=layoutdefine)'], $presenter->layoutLookups);
		self::assertSame('LAYOUT[]', $output, 'the layout renders, and its {ifset content} slot stays empty');
	}

	/**
	 * UIRuntime::initialize() returns before findLayoutTemplateFile() when the template registers no block without a
	 * '_' prefix.
	 */
	public function testBlocklessTemplateNeverConsultsTheLayoutFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutblockless']));

		self::assertSame(
			[],
			$presenter->layoutLookups,
			'no {block}/{define} means an empty block set, and UIRuntime::initialize() then leaves'
				. ' $parentName null without ever asking the presenter for a layout',
		);
		self::assertSame('blockless-body', $output);
	}

	/**
	 * A snippet's block is registered as '_box' and filtered out, so a snippet-only template stays without a layout.
	 */
	public function testSnippetOnlyTemplateNeverConsultsTheLayoutFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutsnippet']));

		self::assertSame([], $presenter->layoutLookups);
		self::assertStringContainsString('snippet-body', $output);
		self::assertStringNotContainsString('LAYOUT[', $output);
	}

	public function testLayoutNoneRendersLayoutLessAndNeverConsultsTheFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutnone']));

		self::assertSame(
			[],
			$presenter->layoutLookups,
			'{layout none} compiles to $this->parentName = false, which fails'
				. ' UIRuntime::initialize()\'s `=== null` guard',
		);
		self::assertSame('none-body', $output);
	}

	public function testExplicitLayoutWinsAndNeverConsultsTheFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutexplicit']));

		self::assertSame(
			[],
			$presenter->layoutLookups,
			'an explicit {layout \'file\'} sets $this->parentName itself - the .latte-side edge'
				. ' extraction already models it, and the auto walk never runs',
		);
		self::assertSame('EXPLICIT[explicit-body]', $output);
	}

	/**
	 * {layout auto} writes the findLayoutTemplateFile() call into the prolog, independent of the block-set condition.
	 */
	public function testLayoutAutoConsultsTheFinderEvenWithoutBlocks(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutauto']));

		self::assertSame(['findLayoutTemplateFile(view=layoutauto)'], $presenter->layoutLookups);
		self::assertSame('LAYOUT[]', $output);
	}

	/**
	 * A dynamic {layout $var} evaluating to null still runs the layout walk, where the model suppresses auto-layout: an
	 * under-approximation.
	 */
	public function testDynamicLayoutResolvingToNullStillFallsThroughToTheFinder(): void
	{
		$presenter = $this->createPresenter();
		$output = $this->render($this->runPresenter($presenter, ['action' => 'layoutdynamic']));

		self::assertSame(['findLayoutTemplateFile(view=layoutdynamic)'], $presenter->layoutLookups);
		self::assertSame('LAYOUT[dynamic-body]', $output);
	}

	private function render(Response $response): string
	{
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(Template::class, $template);

		ob_start();

		try {
			$template->render();
		} finally {
			$output = (string) ob_get_clean();
		}

		return trim($output);
	}

}
