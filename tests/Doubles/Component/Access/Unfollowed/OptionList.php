<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Unfollowed;

use Nette\ComponentModel\Component;

final class OptionList extends Component
{

	/** @var list<string> */
	private array $options = [];

	public function addOption(string $option): void
	{
		$this->options[] = $option;
	}

	/**
	 * @return list<string>
	 */
	public function getOptions(): array
	{
		return $this->options;
	}

}
