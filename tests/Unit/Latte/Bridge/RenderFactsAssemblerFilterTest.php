<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\DescriptionTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterBasePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterHelpers;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FirstClassCallableControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FunctionControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\LoaderFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\OpenFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\RenderFileControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\TryFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\UnrelatedFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineAnonymousFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineTraitFilterControl;
use function array_keys;
use function basename;
use function dirname;
use function realpath;
use function sort;

final class RenderFactsAssemblerFilterTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Helpers = FilterHelpers::class;

	public function testEveryCallableShapeIsRecordedWithItsTarget(): void
	{
		$facts = $this->walk()->factsFor(FilterPresenter::class);

		$presenter = FilterPresenter::class;
		self::assertSame(
			[
				'arrow' => ['stub', 'static function (int $i): int { /** @var int $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS],
				'aware' => ['static', self::Helpers . '::aware', true, Certainty::HAPPENS],
				'email' => ['static', self::Helpers . '::email', false, Certainty::HAPPENS],
				'fmt' => ['instance', self::Helpers . '::format', false, Certainty::HAPPENS],
				'formatDescription' => ['instance', $presenter . '::formatDescription', false, Certainty::HAPPENS],
				'instanceAsStatic' => ['untyped', '', false, Certainty::HAPPENS],
				'invokable' => ['instance', self::Helpers . '::__invoke', false, Certainty::HAPPENS],
				'isSlideType' => ['stub', 'static function (int $type): \Nette\Utils\Html { /** @var \Nette\Utils\Html $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS],
				'maybe' => ['function', 'strtoupper', false, Certainty::MAYBE],
				'missingMethod' => ['untyped', '', false, Certainty::HAPPENS],
				'phone' => ['static', self::Helpers . '::email', false, Certainty::HAPPENS],
				'secret' => ['stub', 'static function (int $i, string ...$rest): ?\\' . $presenter . ' { /** @var ?\\' . $presenter . ' $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS],
				'twice' => ['function', 'strtoupper', false, Certainty::HAPPENS],
				'unresolvable' => ['untyped', '', false, Certainty::HAPPENS],
				'untypedArrow' => ['stub', 'static function ($i) { return \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); }', false, Certainty::HAPPENS],
				'visibleForRole' => ['stub', 'static function (?string $disableFor, int $level = \\' . FilterBasePresenter::class . '::LEVEL): string { /** @var string $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS],
			],
			self::describe($facts),
		);
		self::assertFalse($facts->hasOpenFilterSet());
	}

	public function testTheCallablesDeclaringFilesJoinTheReadSet(): void
	{
		$readSet = $this->walk()->factsFor(FilterPresenter::class)->getReadSet();

		self::assertContains(self::fileOf(FilterHelpers::class), $readSet);
		self::assertContains(self::fileOf(DescriptionTrait::class), $readSet);
	}

	public function testDynamicNameOpensTheFilterSet(): void
	{
		$facts = $this->walk()->factsFor(OpenFilterControl::class);

		self::assertSame([], $facts->getFilters());
		self::assertTrue($facts->hasOpenFilterSet());
	}

	public function testFilterLoaderOpensTheFilterSet(): void
	{
		$facts = $this->walk()->factsFor(LoaderFilterControl::class);

		self::assertSame([], $facts->getFilters());
		self::assertTrue($facts->hasOpenFilterSet());
	}

	public function testUnrelatedReceiverRegistersNothing(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedFilterControl::class);

		self::assertSame([], $facts->getFilters());
		self::assertFalse($facts->hasOpenFilterSet());
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testFirstClassCallables(): void
	{
		$facts = $this->walk()->factsFor(FirstClassCallableControl::class);

		self::assertSame(
			[
				'function' => ['function', 'strtoupper', false, Certainty::HAPPENS],
				'instance' => ['instance', self::Helpers . '::format', false, Certainty::HAPPENS],
				'own' => ['stub', 'static function (int $i): string { /** @var string $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS],
				'static' => ['static', self::Helpers . '::email', false, Certainty::HAPPENS],
			],
			self::describe($facts),
		);
	}

	/**
	 * @return iterable<string, array{class-string}>
	 */
	public static function provideOneLineFilterControls(): iterable
	{
		yield 'another class on the line' => [OneLineFilterControl::class];
		yield 'a trait and a class on the line' => [OneLineTraitFilterControl::class];
		yield 'an anonymous class on the line' => [OneLineAnonymousFilterControl::class];
	}

	/**
	 * @param class-string $control
	 *
	 * @dataProvider provideOneLineFilterControls
	 */
	public function testAMethodFilterIsTypedByItsOwnBodyOfALineHoldingAnotherOfItsName(string $control): void
	{
		self::assertSame(
			['own' => ['stub', 'static function (int $i): string { /** @var string $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }', false, Certainty::HAPPENS]],
			self::describe($this->walk('OneLineBodies')->factsFor($control)),
		);
	}

	public function testRenderWithAFileLinksItLikeSetFile(): void
	{
		$facts = $this->walk()->factsFor(RenderFileControl::class);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		$linked = [];
		foreach ($discovery->getViewCandidates() as $candidates) {
			foreach ($candidates as $candidate) {
				$linked[] = $candidate->getKind() . ' ' . basename($candidate->getPath());
			}
		}

		sort($linked);
		self::assertSame(['setFile fragment.latte', 'setFile rendered.latte'], $linked);
		self::assertSame([], $facts->getSetFileTargets());
		self::assertSame(['count', 'title'], array_keys($facts->getAssignments()));
		self::assertCount(2, $facts->getRenderSites());
	}

	public function testFunctionsAreRecordedLikeFilters(): void
	{
		$facts = $this->walk()->factsFor(FunctionControl::class);

		$functions = [];
		foreach ($facts->getFunctions() as $name => $function) {
			$functions[$name] = [$function->getKind(), $function->getTarget()];
		}

		self::assertSame(
			[
				'money' => ['static', self::Helpers . '::email'],
				'twice' => ['stub', 'static function (int $i): int { /** @var int $ʟ_filterResult */ $ʟ_filterResult = \OriPhpstan\Nette\Latte\Runtime\Helpers::untypedFilter(); return $ʟ_filterResult; }'],
			],
			$functions,
		);
		self::assertSame([], $facts->getFilters());
		self::assertSame([], $facts->getOpenFilterSites());
		self::assertSame(
			[['file' => self::fileOf(
				FunctionControl::class,
			), 'line' => 19, 'method' => FunctionControl::class . '::render()', 'reason' => CallableFact::OPEN_DYNAMIC_NAME]],
			$facts->getOpenFunctionSites(),
		);
	}

	public function testRegistrationsInTryCatchAndFinallyAreRecorded(): void
	{
		self::assertSame(
			[
				'inCatch' => ['function', 'strtolower', false, Certainty::MAYBE],
				'inFinally' => ['function', 'trim', false, Certainty::HAPPENS],
				'inTry' => ['function', 'strtoupper', false, Certainty::MAYBE],
			],
			self::describe($this->walk()->factsFor(TryFilterControl::class)),
		);
	}

	public function testFiltersSurviveTheArrayRoundTrip(): void
	{
		$facts = $this->walk()->factsFor(FilterPresenter::class);

		self::assertSame($facts->toArray(), PhpRenderFacts::fromArray($facts->toArray())->toArray());
	}

	/**
	 * @return array<string, array{string, string, bool, string}>
	 */
	private static function describe(PhpRenderFacts $facts): array
	{
		$described = [];
		foreach ($facts->getFilters() as $name => $filter) {
			self::assertSame($name, $filter->getName());
			self::assertNotSame([], $filter->getSites());
			$described[$name] = [$filter->getKind(), $filter->getTarget(), $filter->isContentAware(), $filter->getCertainty()];
		}

		return $described;
	}

	private function walk(string $root = 'App'): RenderFactsAssembler
	{
		$appRoot = realpath(__DIR__ . '/Fixtures/' . $root);
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

	/**
	 * @param class-string $className
	 */
	private static function fileOf(string $className): string
	{
		$file = (new ReflectionClass($className))->getFileName();
		self::assertIsString($file);

		return $file;
	}

}
