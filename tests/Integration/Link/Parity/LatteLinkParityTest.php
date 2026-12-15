<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Error;
use Latte\CompileException;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Application\UI\Control;
use Nette\Application\UI\InvalidLinkException;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Nette\Bridges\ApplicationLatte\UIMacros;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use const PHP_VERSION_ID;

/**
 * {link}, n:href and {plink} as the installed Latte bridge compiles them: {link} and n:href call link() of the
 * rendering control, {plink} of its presenter; {linkBase} (Latte 3 with nette/application 3.2.7) rewrites destinations
 * at compile time.
 */
final class LatteLinkParityTest extends LinkParityTestCase
{

	private const PARAMS = ['args' => ['id' => 5], 'dest' => 'Target:show', 'action' => 'show', 'base' => 'Admin'];

	private const SHOW = '/?id=5&amp;action=show&amp;presenter=Target';

	public function testPresenterTemplate(): void
	{
		$source = $this->source();

		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link Target:show, 5}'));
		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{plink Target:show, 5}'));
		self::assertSame('ok: <a href="' . self::SHOW . '">x</a>', $this->render($source, '<a n:href="Target:show, 5">x</a>'));
		self::assertSame('ok: <span href="' . self::SHOW . '">x</span>', $this->render($source, '<span n:href="Target:show 5">x</span>'));
		self::assertSame(
			'ok: /?n=1&amp;action=default&amp;do=click&amp;presenter=Source',
			$this->render($source, '{link click!, 1}'),
		);
		self::assertSame(
			'ok: /?probe-id=1&amp;action=default&amp;do=probe-toggle&amp;presenter=Source',
			$this->render($source, '{link probe:toggle!, 1}'),
		);
		self::assertSame('ok: ' . self::SHOW . '#top', $this->render($source, '{link Target:show#top, 5}'));
		self::assertSame('ok: http://localhost' . self::SHOW, $this->render($source, '{link //Target:show, 5}'));
	}

	public function testArguments(): void
	{
		$source = $this->source();

		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link Target:show, id: 5}'));
		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link Target:show, id => 5}'));
		// Unpacked string keys need PHP 8.1; Latte 2 merges an (expanded) array instead.
		self::assertSame(
			PHP_VERSION_ID >= 80_100 ? 'ok: ' . self::SHOW : Error::class . ': Cannot unpack array with string keys',
			$this->render($source, '{link Target:show, ...$args}'),
		);
		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link Target:show, (expand) $args}'));
		// An array literal is one positional argument.
		self::assertSame(
			InvalidLinkException::class . ': Argument $id passed to TargetPresenter::actionShow() must be int, array given.',
			$this->render($source, '{link Target:show, [5]}'),
		);
	}

	public function testDestinationExpressions(): void
	{
		$source = $this->source();

		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link $dest, 5}'));
		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link Target:{$action}, 5}'));
		self::assertSame('ok: ' . self::SHOW, $this->render($source, '{link "Target:show", 5}'));
		self::assertSame(
			InstalledVersionsGuard::latteMajor() >= 3
				? CompileException::class . ": Unexpected ':' (on line 1 at column 13)"
				: 'ok: ' . self::SHOW,
			$this->render($source, '{link Target:show?id=5}'),
		);
	}

	public function testControlTemplate(): void
	{
		$source = $this->source();
		$control = $source->getComponent('probe');
		self::assertInstanceOf(Control::class, $control);

		self::assertSame(
			'ok: /?probe-id=1&amp;action=default&amp;do=probe-toggle&amp;presenter=Source',
			$this->render($control, '{link toggle, 1}'),
		);
		self::assertSame(
			'ok: <a href="/?probe-id=1&amp;action=default&amp;do=probe-toggle&amp;presenter=Source">x</a>',
			$this->render($control, '<a n:href="toggle! 1">x</a>'),
		);
		self::assertSame('ok: ' . self::SHOW, $this->render($control, '{plink Target:show, 5}'));
		self::assertSame(
			InvalidArgumentException::class . ": Component with name 'Target' does not exist.",
			$this->render($control, '{link Target:show, 5}'),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unknown signal 'click', missing handler ProbeControl::handleclick()",
			$this->render($control, '{link click!, 1}'),
		);
	}

	public function testIfCurrentIsGoneIn33(): void
	{
		$source = $this->source();
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
				? CompileException::class . ': Unexpected tag {ifCurrent} (on line 1 at column 1)'
				: 'ok: yes',
			$this->render($source, '{ifCurrent default}yes{/ifCurrent}'),
		);
		self::assertSame('ok: yes', $this->render($source, '{if isLinkCurrent("default")}yes{/if}'));
	}

	public function testLinkBase(): void
	{
		$source = $this->source();
		if (InstalledVersionsGuard::latteMajor() < 3 || !InstalledVersionsGuard::satisfies('nette/application', '>=3.2.7')) {
			self::assertSame(CompileException::class . ': Unknown tag {linkBase}', $this->render($source, "{linkBase Admin}\n{link Users:}"));

			return;
		}

		self::assertSame('ok: /?action=default&amp;presenter=Admin%3AUsers', $this->render($source, "{linkBase Admin}\n{link Users:}"));
		self::assertSame('ok: /?action=default&amp;presenter=Admin%3AUsers', $this->render($source, "{linkBase \$base}\n{link Users:}"));
		// A destination without a colon or starting with one is left as written.
		self::assertSame(
			'ok: /?action=default&amp;presenter=Source /?action=default&amp;presenter=Source /?id=1&amp;action=show&amp;presenter=Target /?n=1&amp;action=default&amp;do=click&amp;presenter=Source',
			$this->render($source, "{linkBase Admin}\n{link this} {link default} {link :Target:show, 1} {link click!, 1}"),
		);
		// A signal of a subcomponent has a colon too: it becomes ':Admin:probe:toggle!'.
		self::assertSame(
			InvalidArgumentException::class . ": Component name must be non-empty alphanumeric string, '' given.",
			$this->render($source, "{linkBase Admin}\n{link probe:toggle!, 1}"),
		);
		self::assertSame(
			CompileException::class . ': {linkBase} must be placed in template head (on line 1 at column 3)',
			$this->render($source, 'x {linkBase Admin}'),
		);

		$control = $source->getComponent('probe');
		self::assertInstanceOf(Control::class, $control);
		self::assertSame(
			'ok: /?probe-id=1&amp;action=default&amp;do=probe-toggle&amp;presenter=Source',
			$this->render($control, "{linkBase Admin}\n{link toggle, 1}"),
		);
		self::assertSame(
			InvalidArgumentException::class . ": Component name must be non-empty alphanumeric string, '' given.",
			$this->render($control, "{linkBase Admin}\n{link inner:deep, x}"),
		);
	}

	public function testLinkGeneratorAsTheControl(): void
	{
		$from32 = InstalledVersionsGuard::satisfies('nette/application', '>=3.2');

		self::assertSame('ok: http://localhost' . self::SHOW, $this->renderWithGenerator('{link Target:show, 5}'));
		self::assertSame(
			'ok: <a href="http://localhost' . self::SHOW . '">x</a>',
			$this->renderWithGenerator('<a n:href="Target:show, id: 5">x</a>'),
		);
		self::assertSame(
			$from32
				? 'ok: http://localhost' . self::SHOW
				: InvalidLinkException::class . ": Presenter name must be alphanumeric string, ':Target' is invalid.",
			$this->renderWithGenerator('{link :Target:show, 5}'),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			$this->renderWithGenerator('{link Target:show}'),
		);
		self::assertStringStartsWith(
			InstalledVersionsGuard::latteMajor() >= 3 ? Error::class . ': Call to a member function link() on null' : 'PHPUnit\\',
			$this->renderWithGenerator('{plink Target:show, 5}'),
		);
	}

	private function render(Control $control, string $source): string
	{
		$template = (new TemplateFactory(self::latteFactory()))->createTemplate($control);
		self::assertInstanceOf(Template::class, $template);
		$template->getLatte()->setLoader(new StringLoader(['main' => $source]));
		$template->setFile('main');

		return self::outcome(static fn () => $template->renderToString(null, self::PARAMS));
	}

	private function renderWithGenerator(string $source): string
	{
		$engine = new Engine();
		if (InstalledVersionsGuard::latteMajor() >= 3) {
			$engine->addExtension(new UIExtension(null));
		} else {
			UIMacros::install($engine->getCompiler());
		}

		$engine->addProvider('uiControl', $this->linkGenerator());
		$engine->setLoader(new StringLoader(['main' => $source]));

		return self::outcome(static fn () => $engine->renderToString('main'));
	}

	private static function latteFactory(): LatteFactory
	{
		if (InstalledVersionsGuard::latteMajor() >= 3) {
			return new UiLatteFactory();
		}

		return new class implements LatteFactory {

			public function create(?Control $control = null): Engine
			{
				return new Engine();
			}

		};
	}

}
