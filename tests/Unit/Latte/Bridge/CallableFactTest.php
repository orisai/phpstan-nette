<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class CallableFactTest extends TestCase
{

	use VersionGroupGate;

	public function testMergingAFactWithItselfRepeatedlyKeepsEachSiteOnce(): void
	{
		$fact = new CallableFact('money', CallableFact::KIND_FUNCTION, 'strrev', false, Certainty::HAPPENS, [
			['file' => 'b.php', 'line' => 7],
			['file' => 'a.php', 'line' => 3],
		]);

		$merged = $fact;
		for ($i = 0; $i < 40; $i++) {
			$merged = $merged->mergedWith($merged);
		}

		self::assertSame(
			[
				['file' => 'a.php', 'line' => 3],
				['file' => 'b.php', 'line' => 7],
			],
			$merged->getSites(),
		);
	}

	/**
	 * A method two classes reach through a trait is one callable, under the first class by name; different callables
	 * stay apart.
	 */
	public function testMergingKeepsEveryDifferentCallableAndOneOfTheSame(): void
	{
		$project = self::method('ProjectPresenter::formatDescription', 'trait.php:5')->renderedBy('Project');
		$download = self::method('DownloadPresenter::formatDescription', 'trait.php:5')->renderedBy('Download');
		foreach ([$project->mergedWith($download), $download->mergedWith($project)] as $same) {
			self::assertSame(CallableFact::KIND_INSTANCE, $same->getKind());
			self::assertSame('DownloadPresenter::formatDescription', $same->getTarget());
			self::assertSame([], $same->getVariants());
		}

		$closure = (new CallableFact(
			'formatDescription',
			CallableFact::KIND_STUB,
			'fn ($v) => $v',
			false,
			Certainty::HAPPENS,
			[],
		))
			->renderedBy('Other');
		$mixed = $project->mergedWith($closure)->mergedWith($download);
		self::assertSame(CallableFact::KIND_UNTYPED, $mixed->getKind());
		self::assertSame(
			[
				[
					'kind' => CallableFact::KIND_INSTANCE,
					'target' => 'DownloadPresenter::formatDescription',
					'contentAware' => false,
					'body' => 'trait.php:5',
					'renderers' => ['Download', 'Project'],
				],
				[
					'kind' => CallableFact::KIND_STUB,
					'target' => 'fn ($v) => $v',
					'contentAware' => false,
					'body' => '',
					'renderers' => ['Other'],
				],
			],
			$mixed->getVariants(),
		);
		self::assertEquals($mixed, CallableFact::fromArray($mixed->toArray()));
	}

	public function testARenderedFactNamesItsRendererInEachCallable(): void
	{
		$project = self::method('ProjectPresenter::formatDescription', 'trait.php:5')->renderedBy('Project');
		self::assertSame(['Project'], $project->toArray()['renderers'] ?? null);
		self::assertEquals($project, CallableFact::fromArray($project->toArray()));

		$closure = new CallableFact(
			'formatDescription',
			CallableFact::KIND_STUB,
			'fn ($v) => $v',
			false,
			Certainty::HAPPENS,
			[],
		);
		$again = $project->mergedWith($closure)->renderedBy('Again');
		$renderers = [];
		foreach ($again->getVariants() as $variant) {
			$renderers[] = $variant['renderers'];
		}

		self::assertSame([['Again'], ['Again']], $renderers);
		self::assertSame(['Again'], $again->toArray()['renderers'] ?? null);
	}

	private static function method(string $target, string $body): CallableFact
	{
		return new CallableFact(
			'formatDescription',
			CallableFact::KIND_INSTANCE,
			$target,
			false,
			Certainty::HAPPENS,
			[],
			$body,
		);
	}

}
