<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use function explode;
use function file_put_contents;
use function getmypid;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function ksort;
use const FILE_APPEND;
use const LOCK_EX;

/**
 * What the process analysing a file had computed when it reached a node of it: at the file's start the inherited or
 * nothing on a worker's first line, at the end of its classes also what the worker's last file computed.
 *
 * @implements Rule<Node>
 */
final class ComputationLogRule implements Rule
{

	private OpenQuestions $questions;

	private string $log;

	/** @var class-string<Node> */
	private string $nodeType;

	/**
	 * @param class-string<Node> $nodeType
	 */
	public function __construct(OpenQuestions $questions, string $log, string $nodeType = FileNode::class)
	{
		$this->questions = $questions;
		$this->log = $log;
		$this->nodeType = $nodeType;
	}

	/**
	 * @return array<int, list<array<string, int>>> the computations at each node logged, by process
	 */
	public static function read(string $log): array
	{
		if (!is_file($log)) {
			return [];
		}

		$byProcess = [];
		foreach (explode("\n", FileSystem::read($log)) as $line) {
			if ($line === '') {
				continue;
			}

			[$pid, $json] = explode("\t", $line, 2);
			$computations = json_decode($json, true);
			$byProcess[(int) $pid][] = is_array($computations) ? $computations : [];
		}

		return $byProcess;
	}

	public function getNodeType(): string
	{
		return $this->nodeType;
	}

	/**
	 * @return list<never>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$computations = $this->questions->computations();
		ksort($computations);
		file_put_contents(
			$this->log,
			getmypid() . "\t" . (string) json_encode((object) $computations) . "\n",
			FILE_APPEND | LOCK_EX,
		);

		return [];
	}

}
