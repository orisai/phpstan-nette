<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class ShapeAnswer
{

	private ?FormShape $shape;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, string> */
	private array $dependencies;

	/** @var list<string> */
	private array $handedPaths;

	/**
	 * @param list<string> $readFiles
	 * @param array<string, string> $dependencies
	 * @param list<string> $handedPaths
	 */
	public function __construct(?FormShape $shape, array $readFiles, array $dependencies, array $handedPaths = [])
	{
		$this->shape = $shape;
		$this->readFiles = $readFiles;
		$this->dependencies = $dependencies;
		$this->handedPaths = $handedPaths;
	}

	/**
	 * @return list<string> the components of the class a helper's form is held at on every call handing it the form,
	 *     empty where a call hands it one no component holds or the answer is no helper's
	 */
	public function getHandedPaths(): array
	{
		return $this->handedPaths;
	}

	/**
	 * Null where the trace knows no form there.
	 */
	public function getShape(): ?FormShape
	{
		return $this->shape;
	}

	/**
	 * @return list<string> the first-party files the answer was read from: an edit of one may change it
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	/**
	 * What a reader of the answer depends on, as DependencyRecorder records it: the first-party files read, those the
	 * value resolution read and the classes found absent.
	 *
	 * @return array<string, string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
