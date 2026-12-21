<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * The class tags of an area, a service tagged `orisai.nette.classTags`.
 */
interface ClassTags
{

	/**
	 * Whether the area is on, so its tags are checked.
	 */
	public function isEnabled(): bool;

	/**
	 * @return list<ClassTag>
	 */
	public function getClassTags(): array;

}
