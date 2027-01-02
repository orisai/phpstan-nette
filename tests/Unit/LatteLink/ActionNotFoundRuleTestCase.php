<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink;

use OriPhpstan\Nette\LatteLink\TemplateActionPages;
use OriPhpstan\Nette\Link\ApplicationVersion;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\LinkJudge;
use OriPhpstan\Nette\Link\LinkReadings;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Link\Rule\LinkCallRule;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\LinkTargets;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sprintf;
use function ucfirst;

/**
 * @extends RuleTestCase<LinkCallRule>
 */
abstract class ActionNotFoundRuleTestCase extends RuleTestCase
{

	use VersionGroupGate;

	protected const FIXTURES = __DIR__ . '/Fixtures';

	protected const TIP = 'nette/application makes the link, but the page it opens ends with an error 404.';

	protected bool $withPages = true;

	protected ?string $loader = self::FIXTURES . '/container-loader.php';

	protected function getRule(): Rule
	{
		$container = self::getContainer();
		$reflectionProvider = $container->getByType(ReflectionProvider::class);
		$pages = $container->getService('orisai.nette.link.actionPages');
		self::assertInstanceOf(TemplateActionPages::class, $pages);

		return new LinkCallRule(
			TestGuard::of($container),
			new LinkReadings(new LinkJudge(
				new DestinationGrammar(ApplicationVersion::get()),
				new LinkTargets(),
				new ArgumentJudge($reflectionProvider, ApplicationVersion::convertsEnums(), false, false),
				$reflectionProvider,
				true,
				new ParameterReads($container->getService('orisai.trace.sharedRichParser'), $reflectionProvider),
				$container->getService('orisai.trace.finality'),
				$this->withPages ? $pages : null,
			), new PresenterMappings($this->loader, new PresenterNamesFactory($reflectionProvider))),
			$container->getService('orisai.nette.link.destinations'),
			ApplicationVersion::atLeast('3.2.0'),
		);
	}

	protected static function message(string $destination, string $action, string $class): string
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

}
