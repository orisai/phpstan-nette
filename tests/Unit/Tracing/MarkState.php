<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Tracing\Compose\DomainState;
use function assert;
use function ksort;

final class MarkState implements DomainState
{

	/** @var array<string, 'always'|'maybe'> */
	private array $marks;

	/**
	 * @param array<string, 'always'|'maybe'> $marks
	 */
	public function __construct(array $marks)
	{
		ksort($marks);
		$this->marks = $marks;
	}

	public function with(string $mark): self
	{
		$marks = $this->marks;
		$marks[$mark] = 'always';

		return new self($marks);
	}

	/**
	 * @return array<string, 'always'|'maybe'>
	 */
	public function getMarks(): array
	{
		return $this->marks;
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		$marks = [];
		foreach ($this->marks + $other->marks as $mark => $_) {
			$marks[$mark] = ($this->marks[$mark] ?? null) === 'always' && ($other->marks[$mark] ?? null) === 'always'
				? 'always'
				: 'maybe';
		}

		return new self($marks);
	}

}
