<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\Summary\ScopeAccess;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Function_;
use function array_keys;

// What the includes of one statement reach of the scope of the body it runs in: the union of their answers' variables
// (null: every local and `$this`) and the files the answers depend on.
final class IncludeReach
{

	/** @var array<string, true>|null */
	private ?array $variables;

	/** @var list<string> */
	private array $dependencies;

	/**
	 * @param array<string, true>|null $variables
	 * @param list<string> $dependencies
	 */
	private function __construct(?array $variables, array $dependencies)
	{
		$this->variables = $variables;
		$this->dependencies = $dependencies;
	}

	public static function of(Stmt $stmt, Frame $frame, MethodSummaries $summaries): self
	{
		$node = $frame->getNode();
		$topLevel = $node instanceof Function_ && $node->name->toString() === MethodSummaries::SCRIPT_NAME;
		$variables = [];
		$dependencies = [];
		foreach (ScopeAccess::includes($stmt) as $include) {
			$answer = $summaries->includeAnswer(new IncludeSite(
				$frame->getFile(),
				$include->getStartLine(),
				$include->getStartFilePos(),
				$include->type,
				$topLevel,
			));
			foreach ($answer->getDependencies() as $file) {
				$dependencies[] = $file;
			}

			$names = $answer->getVariables();
			if ($names === null) {
				$variables = null;
			} elseif ($variables !== null) {
				foreach ($names as $name) {
					$variables[$name] = true;
				}
			}
		}

		return new self($variables, $dependencies);
	}

	// Whether the statement may read or write the local, `this` naming `$this`.
	public function reaches(string $variable): bool
	{
		return $this->variables === null || isset($this->variables[$variable]);
	}

	public function reachesEverything(): bool
	{
		return $this->variables === null;
	}

	/**
	 * @return list<string>
	 */
	public function getVariables(): array
	{
		return $this->variables === null ? [] : array_keys($this->variables);
	}

	/**
	 * @return list<string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
