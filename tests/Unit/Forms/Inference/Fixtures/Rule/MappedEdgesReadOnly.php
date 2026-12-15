<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

/**
 * @property-read string $name
 */
final class MappedEdgesReadOnly
{

	/**
	 * @return mixed
	 */
	public function __get(string $name)
	{
		return null;
	}

}
