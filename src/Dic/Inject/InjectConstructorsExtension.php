<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use PHPStan\Reflection\AdditionalConstructorsExtension;
use PHPStan\Reflection\ClassReflection;

// The inject methods nette/di calls after the constructor initialise what they assign, as the constructor does.
final class InjectConstructorsExtension implements AdditionalConstructorsExtension
{

	/**
	 * @return list<string>
	 */
	public function getAdditionalConstructors(ClassReflection $classReflection): array
	{
		return InjectMembers::methods($classReflection);
	}

}
