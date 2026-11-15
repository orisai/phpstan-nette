<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

// The templates one call renders: absolute paths, `*` in a file name standing for any part of it (every existing
// match is a template the call possibly renders); the argument carrying the template parameters; whether the
// template factory sets the template up (its variables, providers and filters) or a bare engine renders it.
final class LocatedTemplates
{

	/** @var list<string> */
	private array $files;

	private ?int $parametersArgument;

	private bool $factoryDefaults;

	/**
	 * @param list<string> $files
	 */
	public function __construct(array $files, ?int $parametersArgument, bool $factoryDefaults)
	{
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

	// The position of the argument holding the template parameters; null when the call passes none.
	public function getParametersArgument(): ?int
	{
		return $this->parametersArgument;
	}

	public function hasFactoryDefaults(): bool
	{
		return $this->factoryDefaults;
	}

}
