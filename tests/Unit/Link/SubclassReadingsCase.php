<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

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
use OriPhpstan\Trace\Hierarchy\Finality;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function ucfirst;

/**
 * The links of a class an object of which may be of a subclass: abstract, or extended.
 *
 * @extends RuleTestCase<LinkCallRule>
 */
abstract class SubclassReadingsCase extends RuleTestCase
{

	use VersionGroupGate;

	protected const FIXTURES = __DIR__ . '/Fixtures/SubModule';

	protected const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\Link\\Fixtures\\SubModule\\';

	protected function getRule(): Rule
	{
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$finality = self::getContainer()->getService('orisai.trace.finality');
		self::assertInstanceOf(Finality::class, $finality);

		return new LinkCallRule(
			TestGuard::of(self::getContainer()),
			new LinkReadings(new LinkJudge(
				new DestinationGrammar(ApplicationVersion::get()),
				new LinkTargets(),
				new ArgumentJudge($reflectionProvider, ApplicationVersion::convertsEnums(), false, false),
				$reflectionProvider,
				true,
				new ParameterReads(
					self::getContainer()->getService('orisai.trace.sharedRichParser'),
					$reflectionProvider,
				),
				$finality,
			), new PresenterMappings(
				__DIR__ . '/Fixtures/container-loader.php',
				new PresenterNamesFactory($reflectionProvider),
			)),
			self::getContainer()->getService('orisai.nette.link.destinations'),
			ApplicationVersion::atLeast('3.2.0'),
		);
	}

	protected static function signalNotFound(string $signal, string $class): string
	{
		return "Link destination '$signal!' names signal '$signal', but " . self::NS . $class
			. ' has no public method handle' . ucfirst($signal) . '().';
	}

	protected static function opaque(string $destination, string $class): string
	{
		return "Link destination '$destination' depends on the class of the object, and an object of $class may be of a "
			. 'subclass: the link is not checked.';
	}

	protected static function openTip(string $class): string
	{
		return "The subclasses of $class are not all known in an open project: set projectType: closed in an application.";
	}

	protected static function outsideTip(): string
	{
		return 'Nette\Application\UI\Presenter is not part of the analysed project, so its subclasses are not known: '
			. 'type the object as its own class.';
	}

	protected static function absolute(string $tip): string
	{
		return '• ' . $tip . "\n• State the destination absolutely (':Module:Presenter:action') to check it.";
	}

	protected static function signPresenterNotFound(string $destination): string
	{
		return "Link destination '$destination' names presenter 'Sub:Sign', but class " . self::NS
			. 'SignPresenter does not exist.';
	}

}
