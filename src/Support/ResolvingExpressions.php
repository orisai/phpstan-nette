<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use function get_class;
use function spl_object_id;

/**
 * The expressions whose type an extension is resolving, which it leaves to PHPStan when asked for it again meanwhile.
 */
final class ResolvingExpressions
{

	private string $by;

	private OpenResolutions $resolutions;

	/** @var array<string, true> */
	private array $open = [];

	public function __construct(string $by, OpenResolutions $resolutions)
	{
		$this->by = $by;
		$this->resolutions = $resolutions;
	}

	public function has(Expr $expr, Scope $scope, string $as = ''): bool
	{
		$this->resolutions->ask(fn (): string => $this->place($expr, $scope, $as));

		return isset($this->open[self::key($expr, $scope, $as)]);
	}

	public function add(Expr $expr, Scope $scope, string $as = ''): void
	{
		$this->resolutions->enter(fn (): string => $this->place($expr, $scope, $as));
		$this->open[self::key($expr, $scope, $as)] = true;
	}

	public function remove(Expr $expr, Scope $scope, string $as = ''): void
	{
		$this->resolutions->leave();
		unset($this->open[self::key($expr, $scope, $as)]);
	}

	private static function key(Expr $expr, Scope $scope, string $as): string
	{
		return $as . '|' . $scope->getFile() . '|' . spl_object_id($expr);
	}

	private function place(Expr $expr, Scope $scope, string $as): string
	{
		return $this->by . '|' . $as . '|' . $scope->getFile() . '|' . get_class($expr) . '|'
			. $expr->getStartFilePos() . '|' . $expr->getEndFilePos();
	}

}
