<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Model;

use function array_values;
use function is_file;
use function ksort;
use function ltrim;
use function serialize;
use function sha1;
use function sha1_file;
use function strtolower;

// The models every BodyModels service names, by lower-cased modelled class; empty where the bodies are traced in full.
final class BodyModelRegistry
{

	/** @var list<BodyModels> */
	private array $sources;

	private bool $traceInFull;

	/** @var array<string, string>|null */
	private ?array $files = null;

	private ?string $digest = null;

	/**
	 * @param list<BodyModels> $sources
	 */
	public function __construct(array $sources, bool $traceInFull = false)
	{
		$this->sources = $sources;
		$this->traceInFull = $traceInFull;
	}

	// The file holding the models of the class, null where it has none.
	public function fileOf(string $className): ?string
	{
		return $this->modelled()[strtolower(ltrim($className, '\\'))] ?? null;
	}

	// The model file of each modelled class, by lower-cased class.

	/**
	 * @return array<string, string>
	 */
	public function byClass(): array
	{
		return $this->modelled();
	}

	// The files of every model, which the stores' salt hashes.

	/**
	 * @return list<string>
	 */
	public function files(): array
	{
		return array_values($this->modelled());
	}

	// What the stores and the result cache depend on: every model's class and file content, and the switch.
	public function digest(): string
	{
		if ($this->digest !== null) {
			return $this->digest;
		}

		$parts = ['full' => $this->traceInFull];
		foreach ($this->modelled() as $class => $file) {
			$parts[$class] = $file . ':' . (is_file($file) ? (string) sha1_file($file) : '');
		}

		ksort($parts);

		return $this->digest = sha1(serialize($parts));
	}

	/**
	 * @return array<string, string>
	 */
	private function modelled(): array
	{
		if ($this->files !== null) {
			return $this->files;
		}

		$files = [];
		if (!$this->traceInFull) {
			foreach ($this->sources as $source) {
				foreach ($source->modelFiles() as $class => $file) {
					$files[strtolower(ltrim($class, '\\'))] = $file;
				}
			}
		}

		return $this->files = $files;
	}

}
