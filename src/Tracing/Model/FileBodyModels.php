<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Model;

// Public API: the models a configuration names, the modelled class => the file of the class holding its models.
final class FileBodyModels implements BodyModels
{

	/** @var array<string, string> */
	private array $files;

	/**
	 * @param array<string, string> $files
	 */
	public function __construct(array $files)
	{
		$this->files = $files;
	}

	public function modelFiles(): array
	{
		return $this->files;
	}

}
