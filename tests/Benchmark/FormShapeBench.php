<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark;

use Closure;
use LogicException;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Parser\Parser;
use PHPStan\Type\VerbosityLevel;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
use Tally\Attribute\ExpectedFor;
use Tally\ScratchDirectory;
use function assert;
use function error_reporting;
use function gc_disable;
use function strlen;
use const E_ALL;
use const E_DEPRECATED;

/**
 * The scope analysis of the Forms DumpType corpus (tools/tally/analysis/F.neon) with every dumpType() argument
 * resolved, without rules and collectors: the form and component shapes Forms infers. `cold` starts with an empty
 * shape store, `warm` with the store the same pass wrote in a container of its own. Before it, the scope analysis of
 * another project loads and compiles the code the pass goes through.
 */
final class FormShapeBench
{

	/** @var (Closure(): int)|null */
	private ?Closure $pass = null;

	private ScratchDirectory $scratch;

	public function __construct(ScratchDirectory $scratch)
	{
		$this->scratch = $scratch;
	}

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function stores(): iterable
	{
		yield 'cold' => [false];
		yield 'warm' => [true];
	}

	#[Before]
	public function boot(bool $warm): void
	{
		error_reporting(E_ALL & ~E_DEPRECATED);
		gc_disable();

		(self::pass(BenchProject::boot($this->scratch, 'warmup')))();
		if ($warm) {
			(self::pass(BenchProject::boot($this->scratch, 'F')))();
			$this->pass = self::pass(BenchProject::boot($this->scratch, 'F', true));

			return;
		}

		$this->pass = self::pass(BenchProject::boot($this->scratch, 'F'));
	}

	#[DataProvider('stores')]
	#[ExpectedFor(dataSet: 'cold', instructions: '45.00B', cycles: '57.34B', memory: '242.9MiB')]
	#[ExpectedFor(dataSet: 'warm', instructions: '14.72B', cycles: '19.04B', memory: '113.4MiB')]
	public function benchShapes(bool $warm): int
	{
		if ($this->pass === null) {
			throw new LogicException('boot() did not run.');
		}

		return ($this->pass)();
	}

	/**
	 * @return Closure(): int the length of the described dumped types
	 */
	private static function pass(BenchProject $project): Closure
	{
		$container = $project->getContainer();
		$resolver = $container->getByType(NodeScopeResolver::class);
		$scopeFactory = $container->getByType(ScopeFactory::class);
		$parser = $container->getService('defaultAnalysisParser');
		assert($parser instanceof Parser);
		$files = $project->getFiles();

		return static function () use ($resolver, $scopeFactory, $parser, $files): int {
			$resolver->setAnalysedFiles($files);
			$described = 0;
			foreach ($files as $file) {
				$resolver->processNodes(
					$parser->parseFile($file),
					$scopeFactory->create(ScopeContext::create($file)),
					static function (Node $node, Scope $scope) use (&$described): void {
						if (
							!$node instanceof FuncCall
							|| !$node->name instanceof Node\Name
							|| $node->name->toLowerString() !== 'phpstan\dumptype'
							|| !isset($node->getArgs()[0])
						) {
							return;
						}

						$described += strlen(
							$scope->getType($node->getArgs()[0]->value)->describe(VerbosityLevel::precise()),
						);
					},
				);
			}

			return $described;
		};
	}

}
