<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateEffects;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use PHPStan\DependencyInjection\Container;
use function array_keys;
use function count;
use function implode;
use function sort;
use function sprintf;
use function ucfirst;
use const SORT_STRING;

/**
 * Reports a macro needing the `uiControl`, `uiPresenter` or `snippetDriver` provider in a template whose renderers
 * call `createTemplate()` without a control: certainly when every linked renderer does, possibly when some do.
 */
final class ProviderAvailabilityChecker
{

	public const IDENTIFIER = 'orisai.nette.latte.providerUnavailable';

	public const POSSIBLY_IDENTIFIER = 'orisai.nette.latte.providerPossiblyUnavailable';

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	private Container $container;

	private DiscoveryStore $store;

	private TemplateEdgeIndex $index;

	private TemplateNeighbourhood $neighbourhood;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private RenderTimeCustoms $renderTimeCustoms;

	public function __construct(
		Container $container,
		DiscoveryStore $store,
		TemplateEdgeIndex $index,
		TemplateNeighbourhood $neighbourhood,
		bool $enabled,
		RenderTimeCustoms $renderTimeCustoms
	)
	{
		$this->renderTimeCustoms = $renderTimeCustoms;
		$this->container = $container;
		$this->store = $store;
		$this->index = $index;
		$this->neighbourhood = $neighbourhood;
		$this->enabled = $enabled;
	}

	/**
	 * @param list<array{macro: string, provider: string, line: int}> $sites
	 * @return list<Diagnostic>
	 */
	public function check(string $projectRelativePath, array $sites): array
	{
		if ($sites === [] || !$this->enabled) {
			return [];
		}

		[$standalone, $all, $linked, $qualifying] = $this->standaloneRenderers($projectRelativePath);
		$unknownRenderers = $this->unknownRenderersReason($projectRelativePath, $linked, $qualifying);
		if ($unknownRenderers !== null) {
			return $this->unknownRendererDiagnostics($sites, $unknownRenderers);
		}

		if ($standalone === []) {
			return $this->engineWayDiagnostics($projectRelativePath, $sites);
		}

		$diagnostics = [];
		foreach ($sites as $site) {
			$diagnostics[] = $all
				? new Diagnostic(
					self::IDENTIFIER,
					sprintf('%s needs the %s provider, which is undefined here.', $site['macro'], $site['provider']),
					$site['line'],
					'It is only available when createTemplate() receives a control, but every renderer linked to this '
					. 'template creates it standalone (no control argument), so this macro fatals at runtime.',
				)
				: new Diagnostic(
					self::POSSIBLY_IDENTIFIER,
					sprintf(
						'%s needs the %s provider, which might be undefined here.',
						$site['macro'],
						$site['provider'],
					),
					$site['line'],
					sprintf(
						'It is only available when createTemplate() receives a control, but renderer %s creates this '
						. 'template standalone (no control argument), so this macro may fatal at runtime.',
						$standalone[0],
					),
				);
		}

		return $diagnostics;
	}

	/**
	 * @param list<array{macro: string, provider: string, line: int}> $sites
	 * @return list<Diagnostic>
	 */
	private function engineWayDiagnostics(string $projectRelativePath, array $sites): array
	{
		$diagnostics = [];
		foreach ($sites as $site) {
			$availability = $this->renderTimeCustoms->availability(
				'tag',
				$projectRelativePath,
				TemplateEffects::PROVIDER_PREFIX . $site['provider'],
				true,
			);
			if ($availability === null) {
				continue;
			}

			$diagnostics[] = $availability['certain']
				? new Diagnostic(
					self::IDENTIFIER,
					sprintf('%s needs the %s provider, which is undefined here.', $site['macro'], $site['provider']),
					$site['line'],
					ucfirst($availability['reason'] ?? 'no way rendering this template adds it')
						. ', so this macro fatals at runtime.',
				)
				: new Diagnostic(
					self::POSSIBLY_IDENTIFIER,
					sprintf(
						'%s needs the %s provider, which might be undefined here.',
						$site['macro'],
						$site['provider'],
					),
					$site['line'],
					ucfirst($availability['reason'] ?? 'not every way rendering this template adds it')
						. ', so this macro may fatal at runtime.',
				);
		}

		return $diagnostics;
	}

	/**
	 * @param list<string> $linked
	 */
	private function unknownRenderersReason(string $projectRelativePath, array $linked, int $qualifying): ?string
	{
		if ($linked === []) {
			return $this->index->incomingEdges($projectRelativePath) === []
				? 'no include, layout or renderer reaches the template'
				: null;
		}

		return $qualifying === 0
			? 'none of its renderers (' . implode(', ', $linked) . ') could be analysed'
			: null;
	}

	/**
	 * @param list<array{macro: string, provider: string, line: int}> $sites
	 * @return list<Diagnostic>
	 */
	private function unknownRendererDiagnostics(array $sites, string $reason): array
	{
		$diagnostics = [];
		foreach ($sites as $site) {
			$diagnostics[] = new Diagnostic(
				self::POSSIBLY_IDENTIFIER,
				sprintf('%s needs the %s provider, which might be undefined here.', $site['macro'], $site['provider']),
				$site['line'],
				sprintf(
					'It is only available when createTemplate() receives a control, but no renderer of this template is '
					. 'known (%s), so this macro may fatal at runtime.',
					$reason,
				),
			);
		}

		return $diagnostics;
	}

	/**
	 * The renderers of the template and of every template it is reached from, whose providers it gets.
	 *
	 * @return array{list<string>, bool, list<string>, int} the linked renderers proving `CONTROL_NONE` (sorted),
	 *   whether every linked renderer does, every linked renderer (sorted), how many of them qualify
	 */
	private function standaloneRenderers(string $projectRelativePath): array
	{
		$classNames = [];
		$templates = $this->neighbourhood->ancestors($projectRelativePath);
		$templates[] = $projectRelativePath;
		foreach ($templates as $template) {
			foreach ($this->store->recordsForTemplate($template) as $record) {
				$classNames[$record['class']] = true;
			}
		}

		$standalone = [];
		$qualifying = 0;
		foreach (array_keys($classNames) as $className) {
			$facts = $this->recordSource()->factsFor($className);

			if (!Qualification::qualifies($facts)) {
				continue;
			}

			$qualifying++;
			if ($facts->getCreateTemplateControl() === PhpRenderFacts::CONTROL_NONE) {
				$standalone[] = $className;
			}
		}

		sort($standalone, SORT_STRING);
		$linked = array_keys($classNames);
		sort($linked, SORT_STRING);

		return [$standalone, $standalone !== [] && count($standalone) === count($classNames), $linked, $qualifying];
	}

	private function recordSource(): DiscoveryRecordSource
	{
		if ($this->recordSource === null) {
			$recordSource = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
			if (!$recordSource instanceof DiscoveryRecordSource) {
				// @codeCoverageIgnoreStart the extension wires the service to this class
				throw new LogicException(
					self::RECORD_SOURCE_SERVICE_NAME . ' must be a DiscoveryRecordSource service.',
				);
				// @codeCoverageIgnoreEnd
			}

			$this->recordSource = $recordSource;
		}

		return $this->recordSource;
	}

}
