<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use PHPStan\Cache\CacheStorage;
use PHPStan\Parser\PathRoutingParser;
use function array_keys;
use function is_array;
use function strlen;
use function strpos;
use function substr;

final class SimplifiedAstNameScopeCache implements CacheStorage
{

	private const NameScopeMapPrefix = 'ftm-';

	private const SimplifiedPrefix = 'ftm-simplified-';

	private const VariableKeySuffix = '-orisai-simplified-ast';

	private CacheStorage $inner;

	private PathRoutingParser $pathRoutingParser;

	public function __construct(CacheStorage $inner, PathRoutingParser $pathRoutingParser)
	{
		$this->inner = $inner;
		$this->pathRoutingParser = $pathRoutingParser;
	}

	/**
	 * @return mixed
	 */
	public function load(string $key, string $variableKey)
	{
		$file = $this->nameScopeMapFile($key);
		if ($file === null) {
			return $this->inner->load($key, $variableKey);
		}

		$entry = $this->inner->load($this->segregatedKey($file), $variableKey . self::VariableKeySuffix);
		if (
			!is_array($entry)
			|| !isset($entry['simplifiedAst'], $entry['data'])
			|| !is_array($entry['simplifiedAst'])
		) {
			return null;
		}

		foreach ($entry['simplifiedAst'] as $builtFrom => $simplified) {
			if ($this->pathRoutingParser->returnsSimplifiedAst((string) $builtFrom) !== $simplified) {
				return null;
			}
		}

		return $entry['data'];
	}

	/**
	 * @param mixed $data
	 */
	public function save(string $key, string $variableKey, $data): void
	{
		$file = $this->nameScopeMapFile($key);
		if ($file === null) {
			$this->inner->save($key, $variableKey, $data);

			return;
		}

		$builtFrom = [$file];
		if (is_array($data) && isset($data[1]) && is_array($data[1])) {
			$builtFrom = [...$builtFrom, ...array_keys($data[1])];
		}

		$simplifiedAst = [];
		foreach ($builtFrom as $builtFromFile) {
			$simplifiedAst[$builtFromFile] = $this->pathRoutingParser->returnsSimplifiedAst((string) $builtFromFile);
		}

		$this->inner->save(
			$this->segregatedKey($file),
			$variableKey . self::VariableKeySuffix,
			['simplifiedAst' => $simplifiedAst, 'data' => $data],
		);
	}

	private function nameScopeMapFile(string $key): ?string
	{
		if (strpos($key, self::SimplifiedPrefix) === 0) {
			return substr($key, strlen(self::SimplifiedPrefix));
		}

		if (strpos($key, self::NameScopeMapPrefix) === 0) {
			return substr($key, strlen(self::NameScopeMapPrefix));
		}

		return null;
	}

	/**
	 * @return non-empty-string
	 */
	private function segregatedKey(string $file): string
	{
		return ($this->pathRoutingParser->returnsSimplifiedAst(
			$file,
		) ? self::SimplifiedPrefix : self::NameScopeMapPrefix)
			. $file;
	}

}
