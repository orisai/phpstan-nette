<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

/**
 * One component registration ContainerRegistrationDetector read out of a container method's body: the method's own
 * parameter carrying the component's name, and whether the registration is reached unconditionally.
 */
final class DetectedRegistration
{

	private ?string $nameParameter;

	private bool $conditional;

	public function __construct(?string $nameParameter, bool $conditional)
	{
		$this->nameParameter = $nameParameter;
		$this->conditional = $conditional;
	}

	public function getNameParameter(): ?string
	{
		return $this->nameParameter;
	}

	public function isConditional(): bool
	{
		return $this->conditional;
	}

}
