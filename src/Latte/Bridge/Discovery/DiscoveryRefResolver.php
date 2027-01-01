<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use LogicException;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Compile\DiscoveryClassName;
use OriPhpstan\Trace\VendorBoundary;
use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function array_merge;
use function sort;
use const SORT_STRING;

/**
 * The classes a template's discovery references: its store class and the classes of the first-party files of its
 * renderers' read sets, one hop only.
 */
final class DiscoveryRefResolver
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	private Container $container;

	private DiscoveryStore $store;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private FileClassScanner $scanner;

	private VendorBoundary $boundary;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(Container $container, DiscoveryStore $store, bool $enabled, array $firstPartyPaths)
	{
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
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
		// Disabled, the store is never called.
		if (!$this->enabled) {
			return [];
		}

		$names = [];

		// Referencing the class of a store file that does not exist would be class.notFound.
		if ($this->store->hasTemplateFile($relativePath)) {
			$names[DiscoveryClassName::forPath($relativePath)] = true;
		}

		$records = array_merge(
			$this->store->recordsForTemplate($relativePath),
			$this->store->bindingsForTemplate($relativePath),
		);
		foreach ($records as $record) {
			// A record class deleted since the store was written must never be referenced.
			$className = $record['class'];
			$script = ScriptUnit::is($className);
			if (!$script && !$this->isDeclared($className)) {
				continue;
			}

			if (!$script) {
				$names[$className] = true;
			}

			foreach ($this->recordSource()->factsFor($className)->getReadSet() as $file) {
				if (!$this->boundary->isFirstParty($file)) {
					continue;
				}

				$readSetClass = $this->scanner->firstClassLikeIn($file);
				if ($readSetClass === null || !$this->isDeclared($readSetClass)) {
					continue;
				}

				$names[$readSetClass] = true;
			}
		}

		$list = array_keys($names);
		sort($list, SORT_STRING);

		return $list;
	}

	/**
	 * Asked without loading the class: a file PHP cannot compile would end the process.
	 */
	private function isDeclared(string $className): bool
	{
		return $this->container->getByType(ReflectionProvider::class)->hasClass($className);
	}

	private function recordSource(): DiscoveryRecordSource
	{
		if ($this->recordSource === null) {
			$recordSource = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
			if (!$recordSource instanceof DiscoveryRecordSource) {
				// @codeCoverageIgnoreStart the extension's own config defines the service with this class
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
