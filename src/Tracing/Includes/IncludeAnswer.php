<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

use function array_keys;

// What an include site may do to the including scope. The targets are the files it may run (null: not known, an empty
// list: none exists). The variables are the names of the locals the targets may read or write, transitively over what
// they include into the same scope, `this` standing for `$this` (null: any local and `$this`). The dependencies are
// the files whose content decided the answer, the targets among them: the trace reads them, so an answer kept by a
// store is valid while they are unchanged.
final class IncludeAnswer
{

	public const THIS = 'this';

	/** @var list<string>|null */
	private ?array $targets;

	/** @var list<string>|null */
	private ?array $variables;

	/** @var list<string> */
	private array $dependencies;

	/**
	 * @param list<string>|null $targets
	 * @param list<string>|null $variables
	 * @param list<string> $dependencies
	 */
	private function __construct(?array $targets, ?array $variables, array $dependencies)
	{
		$this->targets = $targets;
		$this->variables = $variables;
		$this->dependencies = $dependencies;
	}

	public static function unknown(): self
	{
		return new self(null, null, []);
	}

	/**
	 * @param list<string>|null $targets
	 * @param list<string>|null $variables
	 * @param list<string> $dependencies
	 */
	public static function of(?array $targets, ?array $variables, array $dependencies = []): self
	{
		if ($variables !== null) {
			$unique = [];
			foreach ($variables as $variable) {
				$unique[$variable] = true;
			}

			$variables = array_keys($unique);
		}

		$files = [];
		foreach ([...$dependencies, ...($targets ?? [])] as $file) {
			$files[$file] = true;
		}

		return new self($targets, $variables, array_keys($files));
	}

	/**
	 * @return list<string>|null
	 */
	public function getTargets(): ?array
	{
		return $this->targets;
	}

	/**
	 * @return list<string>|null
	 */
	public function getVariables(): ?array
	{
		return $this->variables;
	}

	/**
	 * @return list<string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
