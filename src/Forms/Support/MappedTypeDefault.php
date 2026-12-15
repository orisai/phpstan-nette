<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Support;

use PHPStan\Reflection\MethodReflection;

/**
 * Whether a values call applies the form's setMappedType(): Nette does for a null return type, and an omitted one is
 * the installed signature's default (null for getUntrustedValues() only from nette/forms 3.2).
 */
final class MappedTypeDefault
{

	/**
	 * @param bool $nullGiven the call passes null as the return type
	 */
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

		return false; // @codeCoverageIgnore a method reflection has at least one variant
	}

}
