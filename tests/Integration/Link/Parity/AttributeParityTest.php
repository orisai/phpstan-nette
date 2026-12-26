<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\AbortException;
use Nette\Application\UI\InvalidLinkException;
use Nette\Routing\Route;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\Status;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function http_build_query;
use function method_exists;

/**
 * Link targets declared with PHP 8 syntax: union and mixed parameters, #[Persistent], #[Parameter], #[Requires] and
 * #[Deprecated] (both read from nette/application 3.2), backed enums (converted from 3.3).
 *
 * @requires PHP >= 8.0
 */
final class AttributeParityTest extends LinkParityTestCase
{

	public function testUnionAndMixedParameters(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: /?id=5&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', [5])),
		);
		self::assertSame(
			'ok: /?id=abc&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', ['abc'])),
		);
		self::assertSame(
			'ok: /?id=1.5&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', [1.5])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $id passed to AttributedPresenter::actionUnion() must be string|int, array given.',
			self::outcome(static fn () => $source->link('Attributed:union', [[1]])),
		);
		self::assertSame(
			'ok: /?value%5B0%5D=1&action=mixed&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:mixed', [[1]])),
		);
		self::assertSame(
			'ok: /?action=mixed&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:mixed')),
		);
		self::assertSame(
			'ok: /?value=5&action=intOrArray&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:intOrArray', ['5'])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $value passed to AttributedPresenter::actionIntOrArray() must be array|int, string given.',
			self::outcome(static fn () => $source->link('Attributed:intOrArray', ['x'])),
		);
	}

	public function testPersistentAttributeIsCheckedAndParameterAttributeIsNot(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidLinkException::class . ": Value passed to persistent parameter 'page' in presenter Source must be int, string given.",
			self::outcome(static fn () => $source->link('Attributed:union', [1, 'page' => 'x'])),
		);
		self::assertSame(
			'ok: /?id=1&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', [1, 'page' => 1])),
		);
		// A #[Parameter] is checked when the target reads it, never by the link: neither its type nor its presence.
		self::assertSame(
			'ok: /?required=x&id=1&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', [1, 'required' => 'x'])),
		);
		self::assertSame(
			'ok: /?id=1&action=union&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:union', [1])),
		);
	}

	public function testRequiresForwardForbidsLinksFrom32(): void
	{
		$source = $this->source();
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
				? InvalidLinkException::class . ": Link to forbidden action 'Attributed:internal' from 'Source:default'."
				: 'ok: /?action=internal&presenter=Attributed',
			self::outcome(static fn () => $source->link('Attributed:internal')),
		);
		self::assertSame(
			AbortException::class . ': ',
			self::outcome(static fn () => $source->forward('Attributed:internal')),
		);
	}

	public function testDeprecatedAttributeWarnsFrom32(): void
	{
		self::assertSame(
			[
				'ok: /?action=retired&presenter=Attributed',
				InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
					? ["16384: Link to deprecated action 'Attributed:retired' from 'Source:default'."]
					: [],
			],
			self::withNotices(fn () => $this->source()->link('Attributed:retired')),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testBackedEnumParameter(): void
	{
		$source = $this->source();
		$from33 = InstalledVersionsGuard::satisfies('nette/application', '>=3.3');
		$typeName = InstalledVersionsGuard::satisfies('nette/application', '>=3.2') ? 'int' : 'integer';
		// Older routers leave the object to http_build_query(), which PHP versions write differently.
		$enum = method_exists(Route::class, 'objectsToArrays')
			? ['name' => 'Active', 'value' => 'active']
			: Status::Active;

		self::assertSame(
			$from33
				? 'ok: /?status=active&action=show&presenter=Enum'
				: 'ok: /?' . http_build_query(['status' => $enum]) . '&action=show&presenter=Enum',
			self::outcome(static fn () => $source->link('Enum:show', [Status::Active])),
		);
		self::assertSame(
			$from33
				? 'ok: /?status=active&action=show&presenter=Enum'
				: InvalidLinkException::class . ': Argument $status passed to EnumPresenter::actionShow() must be Status, string given.',
			self::outcome(static fn () => $source->link('Enum:show', ['active'])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $status passed to EnumPresenter::actionShow() must be Status, string given.',
			self::outcome(static fn () => $source->link('Enum:show', ['nope'])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $status passed to EnumPresenter::actionShow() must be Status, ' . $typeName . ' given.',
			self::outcome(static fn () => $source->link('Enum:show', [1])),
		);
	}

}
