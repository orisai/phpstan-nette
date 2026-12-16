<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * The method tags of an area, a service tagged `orisai.nette.methodTags`.
 */
interface MethodTags
{

	/**
	 * Whether the area is on, so its tags are checked.
	 */
	public function isEnabled(): bool;

	/**
	 * @return list<MethodTag>
	 */
	public function getMethodTags(): array;

}
