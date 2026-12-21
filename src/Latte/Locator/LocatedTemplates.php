<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

use PHPStan\Type\Type;

final class LocatedTemplates
{

	/** @var list<string> */
	private array $files;

	private ?int $parametersArgument;

	private bool $factoryDefaults;

	/** @var array<string, Type> */
	private array $addedVariables;

	/** @var array<string, int> */
	private array $parametersCalls;

	/**
	 * @param list<string> $files
	 * @param array<string, Type> $addedVariables variables the library adds to every render, by name
	 * @param array<string, int> $parametersCalls methods of the object the call returns, each with the position of its
	 *        argument holding further template parameters
	 */
	public function __construct(
		array $files,
		?int $parametersArgument,
		bool $factoryDefaults,
		array $addedVariables = [],
		array $parametersCalls = []
	)
	{
		$this->files = $files;
		$this->parametersArgument = $parametersArgument;
		$this->factoryDefaults = $factoryDefaults;
		$this->addedVariables = $addedVariables;
		$this->parametersCalls = $parametersCalls;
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
	 * @return array<string, Type>
	 */
	public function getAddedVariables(): array
	{
		return $this->addedVariables;
	}

	/**
	 * @return array<string, int>
	 */
	public function getParametersCalls(): array
	{
		return $this->parametersCalls;
	}

	public function hasFactoryDefaults(): bool
	{
		return $this->factoryDefaults;
	}

}
