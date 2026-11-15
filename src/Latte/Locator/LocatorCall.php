<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;

// One call a locator is asked about: the method, the arguments as written and the string each one is known to be,
// and the inputs the answer depends on - every file and directory listing the locator reads besides its own source
// joins the inputs of the render facts, so editing one recomputes them.
final class LocatorCall
{

	private string $method;

	private string $callerFile;

	/** @var list<Expr> */
	private array $arguments;

	/** @var list<string|null> */
	private array $strings;

	/** @var list<string> */
	private array $files = [];

	/** @var list<string> */
	private array $listings = [];

	/**
	 * @param list<Arg> $arguments
	 * @param list<string|null> $strings
	 */
	public function __construct(string $method, string $callerFile, array $arguments, array $strings)
	{
		$this->method = $method;
		$this->callerFile = $callerFile;
		$expressions = [];
		foreach ($arguments as $argument) {
			$expressions[] = $argument->value;
		}

		$this->arguments = $expressions;
		$this->strings = $strings;
	}

	// The located method as `Class::method`, as getCalls() lists it.
	public function getMethod(): string
	{
		return $this->method;
	}

	public function getCallerFile(): string
	{
		return $this->callerFile;
	}

	public function getArgument(int $position): ?Expr
	{
		return $this->arguments[$position] ?? null;
	}

	// The string the argument is known to be - a literal, a class constant - or null.
	public function getStringArgument(int $position): ?string
	{
		return $this->strings[$position] ?? null;
	}

	public function dependsOnFile(string $file): void
	{
		$this->files[] = $file;
	}

	public function dependsOnDirectoryListing(string $directory): void
	{
		$this->listings[] = $directory;
	}

	/**
	 * @return list<string>
	 */
	public function getFileInputs(): array
	{
		return $this->files;
	}

	/**
	 * @return list<string>
	 */
	public function getListingInputs(): array
	{
		return $this->listings;
	}

}
