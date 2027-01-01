<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\FileReplacement;
use PHPStan\Cache\CacheStorage;
use function preg_match;
use function strpos;
use function strtolower;

/**
 * PHPStan's persistent cache storage minus every entry whose key names a `.latte` path; the symbols a template declares
 * are answered from its path, so looking up another name compiles no template.
 */
final class LatteReflectionCacheBypass implements CacheStorage
{

	private CacheStorage $inner;

	private string $projectRoot;

	private FileReplacement $replacement;

	public function __construct(CacheStorage $inner, string $projectRoot, ?FileReplacement $replacement = null)
	{
		$this->inner = $inner;
		$this->projectRoot = $projectRoot;
		$this->replacement = $replacement ?? new FileReplacement();
	}

	/**
	 * @return mixed
	 */
	public function load(string $key, string $variableKey)
	{
		if ($this->isLatteDerived($key)) {
			return $this->presentSymbols($key);
		}

		return $this->inner->load($key, $variableKey);
	}

	/**
	 * @param mixed $data
	 */
	public function save(string $key, string $variableKey, $data): void
	{
		if ($this->isLatteDerived($key)) {
			return;
		}

		$this->inner->save($key, $variableKey, $data);
	}

	/**
	 * @return array{classes: array<string, true>, functions: array<string, true>, constants: array<string, true>}|null
	 */
	private function presentSymbols(string $key): ?array
	{
		if (preg_match('~^osfsl-(.+)-presentSymbols$~Ds', $key, $match) !== 1 || !TemplatePath::is($match[1])) {
			return null;
		}

		$relativePath = ProjectRelativePath::relativize(
			$this->projectRoot,
			$this->replacement->toProject($match[1]),
		);

		return [
			'classes' => [strtolower(TemplateClassName::forPath($relativePath)) => true],
			'functions' => [],
			'constants' => [],
		];
	}

	/** Whether a `.latte` path sits anywhere inside the key (`osfsl-<path>-presentSymbols`). */
	private function isLatteDerived(string $key): bool
	{
		return strpos($key, TemplatePath::Extension) !== false;
	}

}
