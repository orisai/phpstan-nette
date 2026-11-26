<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use PHPStan\Reflection\AdditionalConstructorsExtension;
use PHPStan\Reflection\ClassReflection;
use function strtolower;

// The inject methods nette/di calls after the constructor initialise what they assign, as the constructor does, unless
// the compiled containers create objects of the class and none of them gets the method (ContainerInjections).
final class InjectConstructorsExtension implements AdditionalConstructorsExtension
{

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	/**
	 * @return list<string>
	 */
	public function getAdditionalConstructors(ClassReflection $classReflection): array
	{
		$methods = InjectMembers::methods($classReflection);
		if ($methods === [] || !$this->injections->isActive()) {
			return $methods;
		}

		$answer = $this->injections->answerFor($classReflection->getName());
		$injected = [];
		foreach ($methods as $method) {
			if ($answer->isInjected(strtolower($method))) {
				$injected[] = $method;
			}
		}

		return $injected;
	}

}
