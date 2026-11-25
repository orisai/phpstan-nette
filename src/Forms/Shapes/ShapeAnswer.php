<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class ShapeAnswer
{

	private FormShape $shape;

	/** @var list<string> */
	private array $readFiles;

	/**
	 * @param list<string> $readFiles
	 */
	public function __construct(FormShape $shape, array $readFiles)
	{
		$this->shape = $shape;
		$this->readFiles = $readFiles;
	}

	public function getShape(): FormShape
	{
		return $this->shape;
	}

	// The first-party files the answer was read from: an edit of one may change it.

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

}
