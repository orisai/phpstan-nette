<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark;

use Closure;
use LogicException;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\ScratchDirectory;
use Tests\OriPhpstan\Nette\Benchmark\Outside\ListControl;
use function assert;
use function count;
use function error_reporting;
use function gc_disable;
use const E_ALL;
use const E_DEPRECATED;

/**
 * Several containers over one shape store asking for the form of an abstract base and its subclasses, which two actions
 * write into (tools/tally/analysis/O.neon), as the workers of a run do.
 */
final class SharedStoreBench
{

	private const PROCESSES = 4;

	/** @var (Closure(): int)|null */
	private ?Closure $ask = null;

	private ScratchDirectory $scratch;

	public function __construct(ScratchDirectory $scratch)
	{
		$this->scratch = $scratch;
	}

	#[Before]
	public function boot(): void
	{
		error_reporting(E_ALL & ~E_DEPRECATED);
		gc_disable();

		// Loads and compiles the code every answer goes through.
		(self::asking([BenchProject::boot($this->scratch, 'O')]))();

		$projects = [];
		for ($process = 0; $process < self::PROCESSES; $process++) {
			$projects[] = BenchProject::boot($this->scratch, 'O', $process !== 0);
		}

		$this->ask = self::asking($projects);
	}

	#[Expected(instructions: '7.746B', cycles: '9.241B', memory: '45.25MiB')]
	public function benchOutsideAdds(): int
	{
		if ($this->ask === null) {
			throw new LogicException('boot() did not run.');
		}

		return ($this->ask)();
	}

	/**
	 * @param list<BenchProject> $projects
	 * @return Closure(): int the number of fields of the forms
	 */
	private static function asking(array $projects): Closure
	{
		$processes = [];
		foreach ($projects as $project) {
			$shapes = $project->getContainer()->getService('orisai.nette.forms.tracedShapes');
			assert($shapes instanceof FormShapes);
			$processes[] = $shapes;
		}

		return static function () use ($processes): int {
			$fields = 0;
			foreach ($processes as $process => $shapes) {
				foreach ([ListControl::class, __NAMESPACE__ . '\Outside\List' . ($process + 1) . 'Control'] as $class) {
					$shape = $shapes->shapeOf($class, 'form')->getShape();
					$fields += $shape === null ? 0 : count($shape->getSlots());
				}
			}

			return $fields;
		};
	}

}
