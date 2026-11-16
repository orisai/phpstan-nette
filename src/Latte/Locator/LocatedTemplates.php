<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

final class LocatedTemplates
{

	/** @var list<string> */
	private array $files;

	private ?int $parametersArgument;

	private bool $factoryDefaults;

	/** @var list<string> */
	private array $addedVariables;

	/**
	 * @param list<string> $files
	 * @param list<string> $addedVariables
	 */
	public function __construct(
		array $files,
		?int $parametersArgument,
		bool $factoryDefaults,
		array $addedVariables = []
	)
	{
		$this->addedVariables = $addedVariables;
		$this->files = $files;
		$this->parametersArgument = $parametersArgument;
		$this->factoryDefaults = $factoryDefaults;
	}

	/**
	 * @return list<string>
	 */
	public function getFiles(): array
	{
		return $this->files;
	}

	public function getParametersArgument(): ?int
	{
		return $this->parametersArgument;
	}

	/**
	 * @return list<string>
	 */
	public function getAddedVariables(): array
	{
		return $this->addedVariables;
	}

	public function hasFactoryDefaults(): bool
	{
		return $this->factoryDefaults;
	}

}
