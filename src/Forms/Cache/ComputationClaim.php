<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

/**
 * The right of this process to compute a value its peers wait for (FormShapeCache::claim()).
 */
final class ComputationClaim
{

	/** @var resource */
	private $lock;

	private int $outerRank;

	/**
	 * @param resource $lock
	 */
	public function __construct($lock, int $outerRank)
	{
		$this->lock = $lock;
		$this->outerRank = $outerRank;
	}

	/**
	 * @return resource
	 */
	public function getLock()
	{
		return $this->lock;
	}

	public function getOuterRank(): int
	{
		return $this->outerRank;
	}

}
