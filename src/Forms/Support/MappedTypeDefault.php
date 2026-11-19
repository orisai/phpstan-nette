<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Support;

use PHPStan\Reflection\MethodReflection;

/**
 * Nette resolves the values crate as `$returnType ?? $this->mappedType ?? ArrayHash`, so a null return type applies
 * the form's setMappedType(). Whether an omitted one is null is the installed signature's default: getValues()
 * defaults it to null on every supported version, getUntrustedValues() only from nette/forms 3.2 (ArrayHash before).
 */
final class MappedTypeDefault
{

	public static function applies(MethodReflection $method, bool $nullGiven): bool
	{
		if ($nullGiven) {
			return true;
		}

		foreach ($method->getVariants() as $variant) {
			$returnType = $variant->getParameters()[0] ?? null;
			$default = $returnType !== null ? $returnType->getDefaultValue() : null;

			return $default !== null && $default->isNull()->yes();
		}

		return false;
	}

}
