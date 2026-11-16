<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Latte\Engine;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateApi;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function strtolower;

/**
 * The template methods TemplateApi claims are read by their effects instead of followed: they do on the installed
 * nette/application and latte exactly what TemplateEffects reads off the statement.
 */
final class TemplateApiParityTest extends BaseTestCase
{

	use VersionGroupGate;

	public function testTheClaimedMethodsDoWhatTheDomainReads(): void
	{
		$template = new DefaultTemplate(new Engine());

		$template->addFilter('upper', 'strtoupper');
		$template->addFunction('lower', 'strtolower');
		$template->setFile(__FILE__);
		$template->setParameters(['a' => 1]);
		$template->add('b', 2);

		self::assertContains('upper', array_keys($template->getLatte()->getFilters()));
		self::assertContains('lower', array_keys($template->getLatte()->getFunctions()));
		self::assertSame(__FILE__, $template->getFile());
		self::assertSame(1, $template->getParameters()['a']);
		self::assertSame(2, $template->getParameters()['b']);
		self::assertSame($template->getLatte(), $template->getLatte());
	}

	public function testOnlyTemplateAndEngineMethodsAreClaimed(): void
	{
		self::assertTrue(TemplateApi::models(new ReflectionMethod(Template::class, 'addFilter')));
		self::assertTrue(TemplateApi::models(new ReflectionMethod(DefaultTemplate::class, 'setParameters')));
		self::assertTrue(TemplateApi::models(new ReflectionMethod(Engine::class, 'addFilter')));
		self::assertFalse(TemplateApi::models(new ReflectionMethod(Template::class, 'setTranslator')));
		self::assertFalse(TemplateApi::models(new ReflectionMethod(Engine::class, 'setTempDirectory')));

		foreach (TemplateApi::METHODS as $method) {
			self::assertSame(strtolower($method), $method);
		}
	}

}
