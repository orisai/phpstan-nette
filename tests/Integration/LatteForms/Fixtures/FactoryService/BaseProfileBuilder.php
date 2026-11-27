<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

abstract class BaseProfileBuilder
{

	protected string $lang = 'cs';

	protected int $userId = 0;

	/**
	 * @return $this
	 */
	public function setLang(string $lang): self
	{
		$this->lang = $lang;

		return $this;
	}

	/**
	 * @return $this
	 */
	public function setUserId(int $userId): self
	{
		$this->userId = $userId;

		return $this;
	}

	/**
	 * @return mixed
	 */
	abstract public function create();

}
