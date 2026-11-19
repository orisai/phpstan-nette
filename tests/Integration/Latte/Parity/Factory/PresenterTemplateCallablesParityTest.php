<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory;

use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Bridges\ApplicationLatte\UIExtension;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\Latte3Engines;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\TemplateFactories;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureBridgeLatteFactory;
use function array_keys;
use function array_map;
use function assert;
use function get_object_vars;
use function in_array;

// The functions and filters nette/application registers on a presenter's template engine, run on the installed
// release, and the analysis knowing each of them.
final class PresenterTemplateCallablesParityTest extends BaseTestCase
{

	public function testPresenterTemplateRegistersTheCurrentLinkFunctions(): void
	{
		$functions = $this->functionNames($this->presenterEngine());

		self::assertContains('isLinkCurrent', $functions);
		self::assertContains('isModuleCurrent', $functions);
		self::assertNotContains('isLinkCurrent', $this->functionNames($this->detachedControlEngine()));
	}

	public function testPresenterTemplateRegistersAbsoluteUrlOnLatte3WithApplication32(): void
	{
		$engine = $this->presenterEngine();
		$registered = InstalledVersionsGuard::satisfies('latte/latte', '^3.0')
			&& InstalledVersionsGuard::satisfies('nette/application', '>=3.2');

		self::assertSame($registered, in_array('absoluteUrl', $this->filterNames($engine), true));
		if (!$registered) {
			return;
		}

		$engine->setLoader(new StringLoader());
		self::assertSame('http://localhost/x', $engine->renderToString("{='/x'|absoluteUrl}"));
		self::assertNotContains('absoluteUrl', $this->filterNames($this->detachedControlEngine()));
	}

	// What Latte3EngineReader mirrors: up to nette/application 3.2 TemplateFactory adds UIExtension to an engine
	// LatteFactory created without one, from 3.3 it leaves that to the DI extension's LatteFactory setup.
	public function testTemplateFactoryAddsTheUiExtensionToABareEngineUpToApplication32(): void
	{
		InstalledVersionsGuard::requireLatteMajor(3);
		$control = new class extends Control {

		};

		$engine = $this->engineOf(TemplateFactories::create(new FixtureBridgeLatteFactory())->createTemplate($control));
		$ui = false;
		foreach ($engine->getExtensions() as $extension) {
			$ui = $ui || $extension instanceof UIExtension;
		}

		self::assertSame(InstalledVersionsGuard::satisfies('nette/application', '<3.3'), $ui);
	}

	public function testAnalysisKnowsThePresenterTemplateCallables(): void
	{
		$project = ScratchProject::create('presenter-template-callables');
		try {
			$source = "{if isLinkCurrent('Foo:bar')}a{/if}\n{if isModuleCurrent('Admin')}b{/if}\n{='/x'|absoluteUrl}\n";
			$project->write('src/ui.latte', $source);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		$expected = InstalledVersionsGuard::satisfies('latte/latte', '^3.0')
			&& InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
			? []
			: ["3 orisai.nette.latte.unknownFilter Unknown Latte filter 'absoluteUrl'."];
		self::assertSame($expected, $findings);
	}

	private function presenterEngine(): Engine
	{
		$presenter = PresenterFactory::inject(
			new class extends Presenter {

			},
			null,
			TemplateFactories::create($this->latteFactory()),
		);

		return $this->engineOf($presenter->getTemplate());
	}

	private function detachedControlEngine(): Engine
	{
		$control = new class extends Control {

		};

		return $this->engineOf(TemplateFactories::create($this->latteFactory())->createTemplate($control));
	}

	/**
	 * @param mixed $template
	 */
	private function engineOf($template): Engine
	{
		assert($template instanceof Template);

		return $template->getLatte();
	}

	/**
	 * @return FixtureBridgeLatteFactory|UiLatteFactory
	 */
	private function latteFactory()
	{
		return InstalledVersionsGuard::satisfies('latte/latte', '^3.0')
			? new UiLatteFactory()
			: new FixtureBridgeLatteFactory();
	}

	/**
	 * @return list<string>
	 */
	private function functionNames(Engine $engine): array
	{
		if (InstalledVersionsGuard::satisfies('latte/latte', '^3.0')) {
			return Latte3Engines::functionNames($engine);
		}

		$property = new ReflectionProperty(Engine::class, 'functions');
		$property->setAccessible(true);

		return array_map('strval', array_keys(get_object_vars($property->getValue($engine))));
	}

	/**
	 * @return list<string>
	 */
	private function filterNames(Engine $engine): array
	{
		return array_map('strval', array_keys($engine->getFilters()));
	}

}
