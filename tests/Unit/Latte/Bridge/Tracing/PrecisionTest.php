<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\CreateTemplateCallsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\CreateTemplateClosureControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionAttachmentsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionContentControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionGridControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionHomepagePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionPdfPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionUnrenderedMailer;
use function dirname;
use function implode;
use function ksort;
use function realpath;
use function sort;

/**
 * Fully readable first-party code keeps its findings certain: nothing in these renderers is conditional or unread.
 */
final class PrecisionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{class-string, string, list<string>, array<string, string>, array<string, string>}>
	 */
	public static function provideRenders(): iterable
	{
		$stored = ['filter:stored', 'function:stored', 'tag:stored', 'variable:stored'];
		$handler = 'in a handler of ' . PrecisionGridControl::class . '::reload(), which the event may not run';

		yield 'closures passed while createTemplate() registers' => [
			CreateTemplateClosureControl::class,
			CreateTemplateClosureControl::class . '::render()',
			[],
			['countMark' => 'always'],
			['czDate' => 'always', 'number' => 'always', 'smile' => 'always'],
		];

		yield 'calls between the assignments of createTemplate()' => [
			CreateTemplateCallsControl::class,
			CreateTemplateCallsControl::class . '::render()',
			[],
			[
				'files' => 'always',
				'formId' => 'always',
				'projectEntity' => 'always',
				'projectId' => 'always',
				'upload' => 'always',
			],
			[],
		];

		yield 'a template factory that may throw, reflection and internal functions on the renderer' => [
			PrecisionAttachmentsControl::class,
			PrecisionContentControl::class . '::render()',
			[],
			[
				'files' => 'always',
				'formId' => 'always',
				'projectEntity' => 'always',
				'projectId' => 'always',
				'thumbnailUrl' => 'always',
			],
			[],
		];

		yield 'an abstract hook of an abstract renderer' => [
			PrecisionContentControl::class,
			PrecisionContentControl::class . '::renderSourced()',
			[],
			['sourced' => 'always'],
			[],
		];

		yield 'an event runs the handlers the class appends' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::render()',
			[],
			['afterEvent' => 'always', 'fromHandler' => 'maybe:' . $handler, 'late' => 'maybe:' . $handler],
			[],
		];

		yield 'an event of another object is handed its arguments only' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderForeign()',
			[],
			[],
			[],
		];

		yield 'a static call on a typed expression is followed' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderStatic()',
			[],
			[],
			[],
		];

		yield 'a nullable parameter bound to the renderer dispatches on it, and a link keeps it without opening' => [
			PrecisionPresenter::class,
			"action 'default' of " . PrecisionPresenter::class,
			[],
			['shown' => 'always'],
			[],
		];

		yield 'an object the trace does not model storing the renderer opens it as the renderer' => [
			PrecisionPresenter::class,
			"action 'keep' of " . PrecisionPresenter::class,
			['filter:renderer stored', 'function:renderer stored', 'tag:renderer stored', 'variable:renderer stored'],
			['shown' => 'always'],
			[],
		];

		yield 'a stored closure capturing the template opens it' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderStoredCapture()',
			$stored,
			[],
			[],
		];
	}

	/**
	 * @param class-string $class
	 * @param list<string> $openings
	 * @param array<string, string> $variables
	 * @param array<string, string> $filters
	 *
	 * @dataProvider provideRenders
	 */
	public function testReadableCodeStaysCertain(
		string $class,
		string $label,
		array $openings,
		array $variables,
		array $filters
	): void
	{
		$found = null;
		foreach ($this->walk()->factsFor($class)->getRenderContexts() as $context) {
			if ($context->getLabel() === $label) {
				$found = $context;
			}
		}

		self::assertNotNull($found);
		$actualOpenings = [];
		foreach ($found->getOpenings() as $opening) {
			$actualOpenings[] = $opening['type'] . ':' . $opening['reason'];
		}

		sort($actualOpenings);
		$actualVariables = [];
		foreach ($found->getVariables() as $name => $variable) {
			$actualVariables[$name] = $variable['always'] ? 'always' : 'maybe:' . $variable['reason'];
		}

		ksort($actualVariables);
		$actualFilters = [];
		foreach ($found->getRegistrations('filter') as $name => $registration) {
			$actualFilters[$name] = $registration['always'] ? 'always' : 'maybe:' . $registration['reason'];
		}

		ksort($actualFilters);
		self::assertSame($openings, $actualOpenings);
		self::assertSame($variables, $actualVariables);
		self::assertSame($filters, $actualFilters);
	}

	// A renderer whose render the trace does not see: what each way into it does on every path returning from it is
	// certain, a guard throwing before it included.
	public function testRegistrationsOfARendererWithoutASeenRenderStayCertain(): void
	{
		$facts = $this->walk()->factsFor(PrecisionUnrenderedMailer::class);
		self::assertSame([], $facts->getRenderContexts());

		$variables = [];
		foreach ($facts->getAssignments() as $name => $assignment) {
			$variables[$name] = $assignment->getTypeString() . ' ' . $assignment->getCertainty();
		}

		$filters = [];
		foreach ($facts->getFilters() as $name => $filter) {
			$filters[$name] = $filter->getCertainty();
		}

		self::assertSame(
			['reminder' => 'bool happens', 'sender' => 'string happens', 'subject' => 'string|null happens'],
			$variables,
		);
		self::assertSame(['trimmed' => 'happens', 'upper' => 'happens'], $filters);
		self::assertSame([], $facts->getOpenFilterSites());
	}

	// A presenter building a template per action and handing it on: what each action assigns on its template is certain
	// for that template's file, a guard redirecting or throwing before the template exists takes nothing from it, and
	// a text response or a string cast is a render.
	public function testTemplatesAPresenterBuildsPerActionKeepTheirOwnAssignments(): void
	{
		$facts = $this->walk()->factsFor(PrecisionPdfPresenter::class);
		$described = [];
		foreach (['render' => $facts->getRenderContexts(), 'end' => $facts->getEndContexts()] as $kind => $contexts) {
			foreach ($contexts as $context) {
				$variables = [];
				foreach ($context->getVariables() as $name => $variable) {
					$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
				}

				sort($variables);
				$described[] = $kind . ' ' . $context->getFile() . ': ' . implode(', ', $variables);
			}
		}

		self::assertSame([
			'render App/Precision/templates/mail.latte: greeting, logo',
			'render App/Precision/templates/preview.latte: logo, title',
			'end App/Precision/templates/help.latte: download, extra (maybe), logo',
			'end App/Precision/templates/instruction.latte: logo, project',
		], $described);
	}

	// Every path of a presenter redirects before its render: none renders a template, so a template of its view, and
	// a layout above it, is rendered elsewhere if at all and its renderer adds no way to the templates it reaches.
	public function testAPresenterWhosePathsAllRedirectRendersItsTemplatesOnlyElsewhere(): void
	{
		$facts = $this->walk()->factsFor(PrecisionHomepagePresenter::class);

		self::assertSame([], $facts->getRenderContexts());
		self::assertTrue($facts->isLifecycleTraced());
		self::assertTrue(RenderContextSelection::isUnrendered(
			$facts,
			CandidatePath::KIND_FORMULA,
			'default',
			'App/Precision/templates/Homepage/default.latte',
		));
		self::assertTrue(RenderContextSelection::isUnrendered(
			$facts,
			CandidatePath::KIND_LAYOUT,
			null,
			'App/Precision/templates/@layout.latte',
		));
	}

	private function walk(): PhpRenderWalk
	{
		$appRoot = realpath(__DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new PhpRenderWalk(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
		);
	}

}
