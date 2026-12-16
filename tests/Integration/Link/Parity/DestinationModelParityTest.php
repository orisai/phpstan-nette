<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use OriPhpstan\Nette\Link\Destination\Destination;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\Destination\DestinationProblem;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Throwable;
use function assert;
use function is_string;
use function parse_str;
use function parse_url;
use function restore_error_handler;
use function set_error_handler;
use function strtr;
use function substr;
use const PHP_URL_QUERY;

/**
 * The link model reads each destination as the installed nette/application does: a destination the model refuses
 * fails in Nette, and one it reads links the presenter, action and signal the model names.
 */
final class DestinationModelParityTest extends LinkParityTestCase
{

	private const ALIAS_TARGET = 'Admin:Dash:';

	/**
	 * @return iterable<string, array{string, LinkContext::*, list<mixed>, string, string}>
	 */
	public static function provideCases(): iterable
	{
		return DestinationCases::cases();
	}

	/**
	 * @param LinkContext::* $context
	 * @param list<mixed> $args
	 *
	 * @dataProvider provideCases
	 */
	public function testTheModelReadsTheDestinationAsNette(
		string $destination,
		string $context,
		array $args,
		string $model31,
		string $model32
	): void
	{
		$version = InstalledVersionsGuard::version('nette/application');
		assert($version !== null);
		$parsed = (new DestinationGrammar($version))->parse($destination, $context);

		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.2') ? $model32 : $model31,
			$parsed instanceof Destination ? $parsed->describe() : DestinationCases::PROBLEM,
		);
		self::assertSame(self::expected($parsed, $context), $this->nette($destination, $context, $args));
	}

	/**
	 * @param Destination|DestinationProblem $parsed
	 * @param LinkContext::* $context
	 */
	private static function expected($parsed, string $context): string
	{
		if (!$parsed instanceof Destination) {
			return DestinationCases::PROBLEM;
		}

		if ($parsed->getKind() === Destination::ALIAS) {
			return self::ALIAS_TARGET . 'default';
		}

		if ($parsed->getKind() === Destination::SIGNAL) {
			$path = (string) $parsed->getComponentPath();
			$signal = (string) $parsed->getSignal();
			$prefix = $context === LinkContext::COMPONENT ? 'probe-' : '';
			$do = $path === '' ? $signal : strtr($path, ':', '-') . '-' . $signal;

			return 'Source:default' . ($signal === 'this' ? '' : ' do=' . $prefix . $do);
		}

		$presenter = $parsed->getPresenter();
		$presenter = $presenter === null ? 'Source' : ($presenter[0] === ':' ? substr($presenter, 1) : $presenter);
		$action = $parsed->getAction();

		return $presenter . ':' . ($action === null || $action === '' ? 'default' : $action);
	}

	/**
	 * @param LinkContext::* $context
	 * @param list<mixed> $args
	 */
	private function nette(string $destination, string $context, array $args): string
	{
		$factory = $this->presenterFactory();
		if (InstalledVersionsGuard::satisfies('nette/application', '>=3.2')) {
			$factory->setAliases(['home' => self::ALIAS_TARGET]);
		}

		set_error_handler(static fn (): bool => true);
		try {
			if ($context === LinkContext::GENERATOR) {
				$url = $this->linkGenerator($factory)->link($destination, $args);
			} else {
				$source = $this->current(new SourcePresenter(), 'Source', [], $factory);
				$component = $context === LinkContext::COMPONENT ? $source->getComponent('probe') : $source;
				// @phpstan-ignore orisai.nette.component.possiblyUnattachedParentAccess
				$url = $component->link($destination, ...$args);
			}
		} catch (Throwable $e) {
			return DestinationCases::PROBLEM;
		} finally {
			restore_error_handler();
		}

		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		$presenter = $query['presenter'] ?? '?';
		$action = $query['action'] ?? '?';
		$do = $query['do'] ?? null;

		return (is_string($presenter) ? $presenter : '?') . ':' . (is_string($action) ? $action : '?')
			. (is_string($do) ? ' do=' . $do : '');
	}

}
