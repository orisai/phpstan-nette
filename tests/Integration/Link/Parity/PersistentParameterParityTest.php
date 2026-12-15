<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\BadRequestException;
use Nette\Application\UI\InvalidLinkException;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagerControl;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PersistentSourcePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/**
 * Persistent parameters in links: which are carried, which are checked, and against which presenter. The fixtures
 * declare them with the annotation every supported PHP reads; nette/application 3.3 deprecates it.
 */
final class PersistentParameterParityTest extends LinkParityTestCase
{

	public function testCarriedToThePresentersSharingTheirDeclaration(): void
	{
		$source = $this->persistentSource(['lang' => 'cs', 'theme' => 'dark']);

		self::assertSame(
			'ok: /?lang=cs&theme=dark&action=default&presenter=PersistentSource',
			$this->link($source, 'this'),
		);
		// lang is declared by PersistentSourcePresenter only, theme by the ancestor both presenters share.
		self::assertSame(
			'ok: /?theme=dark&action=default&presenter=PersistentTarget',
			$this->link($source, 'PersistentTarget:'),
		);
		self::assertSame('ok: /?action=default&presenter=Target', $this->link($source, 'Target:'));
		// The default value is not transmitted.
		self::assertSame(
			'ok: /?theme=dark&action=default&presenter=PersistentSource',
			$this->link($source, 'this', ['lang' => 'en']),
		);
	}

	public function testCheckedAgainstTheCurrentAndTheTargetPresenter(): void
	{
		$source = $this->persistentSource();
		self::assertSame(
			InvalidLinkException::class . ": Value passed to persistent parameter 'lang' in presenter PersistentSource must be string, array given.",
			$this->link($source, 'this', ['lang' => [1]]),
		);
		// The target's own parameter, reported with the name of the current presenter.
		self::assertSame(
			InvalidLinkException::class . ": Value passed to persistent parameter 'limit' in presenter PersistentSource must be "
				. (InstalledVersionsGuard::satisfies('nette/application', '>=3.2') ? 'int' : 'integer') . ', string given.',
			$this->link($source, 'PersistentTarget:', ['limit' => 'abc']),
		);
		self::assertSame(
			InvalidLinkException::class . ": Value passed to persistent parameter 'sort' in presenter PersistentSource must be scalar, array given.",
			$this->link($source, 'PersistentTarget:', ['sort' => [1]]),
		);
		self::assertSame('ok: /?action=default&presenter=PersistentTarget', $this->link($source, 'PersistentTarget:', ['limit' => 10]));
	}

	public function testARequiredParameterIsSatisfiedByTheCurrentState(): void
	{
		$source = $this->persistentSource(['id' => '7']);
		self::assertSame('ok: /?id=7&action=edit&presenter=PersistentSource', $this->link($source, 'edit'));
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by PersistentTargetPresenter::actionEdit()',
			$this->link($source, 'PersistentTarget:edit'),
		);
		// A persistent parameter at its default counts as present, and the request fills it in from the property.
		self::assertSame('ok: /?id=7&action=locale&presenter=PersistentSource', $this->link($source, 'locale'));
	}

	public function testComponentParametersAreCheckedFromTheComponentOnly(): void
	{
		$source = $this->persistentSource();
		$pager = $source->getComponent('pager');
		self::assertInstanceOf(PagerControl::class, $pager);

		self::assertSame(
			InvalidLinkException::class . ": Value passed to persistent parameter 'page' in component 'pager' must be "
				. (InstalledVersionsGuard::satisfies('nette/application', '>=3.2') ? 'int' : 'integer') . ', string given.',
			$this->link($pager, 'this', ['page' => 'abc']),
		);
		self::assertSame('ok: /?pager-page=2&action=default&presenter=PersistentSource', $this->link($pager, 'this', ['page' => 2]));
		self::assertSame('ok: /?pager-page=2&action=default&do=pager-go&presenter=PersistentSource', $this->link($pager, 'go!', ['page' => 2]));
		// From the presenter, a parameter named by its component path is passed on unchecked.
		self::assertSame('ok: /?pager-page=abc&action=default&presenter=PersistentSource', $this->link($source, 'this', ['pager-page' => 'abc']));
	}

	public function testAWrongValueInTheRequestIsABadRequest(): void
	{
		[$outcome] = self::withNotices(
			fn () => $this->current(new PersistentSourcePresenter(), 'PersistentSource', ['lang' => ['x']])->getName(),
		);

		self::assertSame(
			BadRequestException::class . ": Value passed to persistent parameter 'lang' in presenter PersistentSource must be string, array given.",
			$outcome,
		);
	}

	/**
	 * The inherited property is read once in the subclass and once in its ancestor; the reflection caches per process.
	 *
	 * @runInSeparateProcess
	 */
	public function testAnnotationIsDeprecatedIn33(): void
	{
		[, $notices] = self::withNotices(
			fn () => $this->current(new PersistentSourcePresenter(), 'PersistentSource')->getName(),
		);

		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
				? [
					'16384: Annotation @persistent is deprecated, use #[Nette\Application\Attributes\Persistent] (used in PersistentSourcePresenter::$lang)',
					'16384: Annotation @persistent is deprecated, use #[Nette\Application\Attributes\Persistent] (used in PersistentSourcePresenter::$id)',
					'16384: Annotation @persistent is deprecated, use #[Nette\Application\Attributes\Persistent] (used in ThemedPresenter::$theme)',
					'16384: Annotation @persistent is deprecated, use #[Nette\Application\Attributes\Persistent] (used in ThemedPresenter::$theme)',
				]
				: [],
			$notices,
		);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function persistentSource(array $params = []): PersistentSourcePresenter
	{
		$presenter = new PersistentSourcePresenter();
		[$outcome] = self::withNotices(fn () => $this->current($presenter, 'PersistentSource', $params)->getName());
		self::assertSame('ok: PersistentSource', $outcome);

		return $presenter;
	}

	/**
	 * @param array<string, mixed> $args
	 */
	private function link(\Nette\Application\UI\Component $component, string $destination, array $args = []): string
	{
		return self::withNotices(static fn () => $component->link($destination, $args))[0];
	}

}
