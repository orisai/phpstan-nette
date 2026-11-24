<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures;

final class DeclaredReceivers
{

	private DeclaredTarget $property;

	public function __construct(DeclaredTarget $property)
	{
		$this->property = $property;
	}

	/**
	 * @param mixed $untyped
	 * @param DeclaredTarget $documented
	 */
	public function cases(DeclaredTarget $param, $untyped, $documented, ?DeclaredTarget $nullable): void
	{
		$once = new DeclaredTarget();
		$twice = new DeclaredTarget();
		$twice = $untyped;
		$chained = $param->next();
		$static = DeclaredTarget::make();
		$byReference = new DeclaredTarget();
		$capture = static function () use (&$byReference): void {
		};
		$fromLocal = $once->next();
		[$listed] = [new DeclaredTarget()];
		probe(
			$param,
			$untyped,
			$documented,
			$nullable,
			$once,
			$twice,
			$chained,
			$static,
			$byReference,
			$fromLocal,
			$listed,
			$this->property,
			$this->property->next(),
			new DeclaredTarget(),
			$unknown,
		);
	}

}
