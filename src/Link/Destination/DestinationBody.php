<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

use OriPhpstan\Trace\Facts\VariableEffects;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Type\Type;

/**
 * The code an expression giving a destination stands in: a body read from its source, or the scope of the link itself.
 */
final class DestinationBody
{

	private ?ClassReflection $object;

	private ?ClassReflection $lexical;

	private ?VariableEffects $effects;

	private ?ParametersAcceptor $signature;

	private ?Scope $scope;

	/**
	 * @param ClassReflection|null $object the class of `$this` and `static`
	 * @param ClassReflection|null $lexical the class `self` is
	 * @param VariableEffects|null $effects null for the scope of the link
	 * @param ParametersAcceptor|null $signature null for a closure
	 * @param Scope|null $scope null for a body read from its source
	 */
	public function __construct(
		?ClassReflection $object,
		?ClassReflection $lexical,
		?VariableEffects $effects,
		?ParametersAcceptor $signature,
		?Scope $scope = null
	)
	{
		$this->object = $object;
		$this->lexical = $lexical;
		$this->effects = $effects;
		$this->signature = $signature;
		$this->scope = $scope;
	}

	public function getObject(): ?ClassReflection
	{
		return $this->object;
	}

	public function getLexical(): ?ClassReflection
	{
		return $this->lexical;
	}

	public function getEffects(): ?VariableEffects
	{
		return $this->effects;
	}

	public function getScope(): ?Scope
	{
		return $this->scope;
	}

	public function parameterType(string $name): ?Type
	{
		foreach ($this->signature === null ? [] : $this->signature->getParameters() as $parameter) {
			if ($parameter->getName() === $name && !$parameter->isVariadic()) {
				return $parameter->getType();
			}
		}

		return null;
	}

}
