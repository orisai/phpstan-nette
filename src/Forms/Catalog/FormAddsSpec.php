<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

/**
 * One valid `@orisai-nette-form-adds $param [ControlClass]` occurrence: the parameter carrying the component name, its position in
 * the annotated method's own signature, and the control class the call registers.
 */
final class FormAddsSpec
{

	private string $parameterName;

	private int $parameterIndex;

	private ?string $controlClass;

	public function __construct(string $parameterName, int $parameterIndex, ?string $controlClass)
	{
		$this->parameterName = $parameterName;
		$this->parameterIndex = $parameterIndex;
		$this->controlClass = $controlClass;
	}

	public function getParameterName(): string
	{
		return $this->parameterName;
	}

	public function getParameterIndex(): int
	{
		return $this->parameterIndex;
	}

	/**
	 * @return string|null null when the tag names no class and the declared return type is the source
	 */
	public function getControlClass(): ?string
	{
		return $this->controlClass;
	}

}
