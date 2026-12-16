<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink;

use OriPhpstan\Nette\LatteLink\TemplateActionPages;
use OriPhpstan\Nette\Link\ApplicationVersion;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\LinkJudge;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Link\Rule\LinkCallRule;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\LinkTargets;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\ExportPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\GuardedPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\PagePresenter;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\SelfLinkPresenter;
use function sprintf;
use function ucfirst;

/**
 * @extends RuleTestCase<LinkCallRule>
 */
final class ActionNotFoundRuleTest extends RuleTestCase
{

	private const FIXTURES = __DIR__ . '/Fixtures';

	private const TIP = 'nette/application makes the link, but the page it opens ends with an error 404.';

	private bool $withPages = true;

	protected function getRule(): Rule
	{
		$container = self::getContainer();
		$reflectionProvider = $container->getByType(ReflectionProvider::class);
		$pages = $container->getService('orisai.nette.link.actionPages');
		self::assertInstanceOf(TemplateActionPages::class, $pages);

		return new LinkCallRule(
			TestGuard::of($container),
			new LinkJudge(
				new DestinationGrammar(ApplicationVersion::get()),
				new LinkTargets(),
				new ArgumentJudge($reflectionProvider, ApplicationVersion::atLeast('3.3.0'), false, false),
				$reflectionProvider,
				true,
				new ParameterReads($container->getService('orisai.trace.sharedRichParser')),
				null,
				$this->withPages ? $pages : null,
			),
			new PresenterMappings(self::FIXTURES . '/container-loader.php'),
			ApplicationVersion::atLeast('3.2.0'),
		);
	}

	public function testLinksOfAnotherPresenter(): void
	{
		$page = PagePresenter::class;
		$this->analyse([self::FIXTURES . '/ActionLinks.php'], [
			[self::message('Pages:Page:missing', 'missing', $page), 12, self::TIP],
			[self::message('Pages:Page:', 'default', $page), 13, self::TIP],
			[self::message('Pages:Export:other', 'other', ExportPresenter::class), 18, self::TIP],
			[self::message('Pages:Guarded:missing', 'missing', GuardedPresenter::class), 20, self::TIP],
			[self::message('Pages:Page:missing', 'missing', $page), 25, self::TIP],
			[
				"Link destination 'Pages:Page:missing' passes positional arguments, "
				. "but $page has neither actionMissing() nor renderMissing() to take them.",
				25,
			],
		]);
	}

	public function testLinksOfTheLinkingPresenter(): void
	{
		$this->analyse([self::FIXTURES . '/SelfLinkPresenter.php'], [
			[self::message('missing', 'missing', SelfLinkPresenter::class), 12, self::TIP],
		]);
	}

	public function testWithoutAnswersOfPagesNothingIsReported(): void
	{
		$this->withPages = false;
		$this->analyse([self::FIXTURES . '/SelfLinkPresenter.php'], []);
	}

	private static function message(string $destination, string $action, string $class): string
	{
		return sprintf(
			"Link destination '%s' names action '%s', but %s has neither action%s(), render%s() nor a template for it.",
			$destination,
			$action,
			$class,
			ucfirst($action),
			ucfirst($action),
		);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/action-pages.neon'];
	}

}
