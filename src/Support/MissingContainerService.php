<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use RuntimeException;

/**
 * A service a container does not give, with the reason.
 */
final class MissingContainerService extends RuntimeException
{

	private bool $absent;

	/**
	 * @param bool $absent whether the container has no service of the type at all
	 */
	public function __construct(string $reason, bool $absent)
	{
		parent::__construct($reason);
		$this->absent = $absent;
	}

	public function isAbsent(): bool
	{
		return $this->absent;
	}

}
