<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * A class tag whose bound holds for every class below it, also below one declaring the tag without a bound.
 */
interface BoundedClassTag extends ClassTag
{

	/** Whether the value declares a bound, which then stands for the ones above it. */
	public function hasBound(TagValue $value): bool;

	/**
	 * Why a value breaks a bound declared above the nearest declaration.
	 *
	 * @return string|null null where the value lies within the bound
	 */
	public function outsideBound(TagValue $value, TagValue $bounding): ?string;

}
