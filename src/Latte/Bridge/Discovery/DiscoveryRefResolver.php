<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use LogicException;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Compile\DiscoveryClassName;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Nette\Tracing\Support\RuntimeClasses;
use PHPStan\DependencyInjection\Container;
use function array_keys;
use function sort;
use const SORT_STRING;

// Single-hop DIRECT edges only, to the first-party files of a renderer's read set: a vendor file it follows is no
// class a generated template may depend on - a vendor update re-analyses everything anyway, and nothing about vendor is
// ever reported. A signature-level PHP edit reanalyzes the linked template on the
// same warm run, a body-only edit reaches it one run later through the writer-rewritten store file.
// The record source is resolved lazily BY SERVICE NAME because the routing parser holds this
// resolver, and a constructor-eager walk would chain reflectionProvider -> source locators ->
// defaultAnalysisParser back into that parser's own construction.
final class DiscoveryRefResolver
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	private Container $container;

	private DiscoveryStore $store;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private FileClassScanner $scanner;

	private FirstPartyPaths $firstPartyPaths;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(Container $container, DiscoveryStore $store, bool $enabled, array $firstPartyPaths)
	{
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->container = $container;
		$this->store = $store;
		$this->enabled = $enabled;
		$this->scanner = new FileClassScanner();
	}

	/**
	 * @return list<string>
	 */
	public function refClassNamesFor(string $relativePath): array
	{
		// Opt-in gate: disabled never calls into the store at all (SiteScopeStore discipline).
		if (!$this->enabled) {
			return [];
		}

		$names = [];

		// Self-ref only when the store file already EXISTS on disk - referencing a class whose
		// file does not exist would be class.notFound (the hasSlice() precedent).
		if ($this->store->hasTemplateFile($relativePath)) {
			$names[DiscoveryClassName::forPath($relativePath)] = true;
		}

		foreach ($this->store->recordsForTemplate($relativePath) as $record) {
			// A record class deleted since the store was written must never be referenced.
			$className = $record['class'];
			$script = ScriptUnit::is($className);
			if (!$script && !RuntimeClasses::isClass($className)) {
				continue;
			}

			if (!$script) {
				$names[$className] = true;
			}

			foreach ($this->recordSource()->factsFor($className)->getReadSet() as $file) {
				if (!$this->firstPartyPaths->contains($file)) {
					continue;
				}

				$readSetClass = $this->scanner->firstClassLikeIn($file);
				if ($readSetClass === null || !RuntimeClasses::isClassLike($readSetClass)) {
					continue;
				}

				$names[$readSetClass] = true;
			}
		}

		$list = array_keys($names);
		sort($list, SORT_STRING);

		return $list;
	}

	private function recordSource(): DiscoveryRecordSource
	{
		if ($this->recordSource === null) {
			$recordSource = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
			if (!$recordSource instanceof DiscoveryRecordSource) {
				throw new LogicException(
					self::RECORD_SOURCE_SERVICE_NAME . ' must be a DiscoveryRecordSource service.',
				);
			}

			$this->recordSource = $recordSource;
		}

		return $this->recordSource;
	}

}
