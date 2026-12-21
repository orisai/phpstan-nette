<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * A PHPDoc tag that a subclass or an override without the tag inherits and one with it must keep compatible.
 */
interface Tag
{

	/**
	 * @return string the tag as written, e.g. `@orisai-nette-form-adds`
	 */
	public function getName(): string;

	/**
	 * @return string the identifier prefix of the tag's area, e.g. `orisai.nette.forms`
	 */
	public function getIdentifierPrefix(): string;

	/**
	 * What the tag tells a caller, each part read out (an override may narrow it), passed in (an override may widen it)
	 * or both (an override keeps it).
	 *
	 * @return non-empty-list<TagPart>
	 */
	public function getParts(): array;

	public function isWrittenIn(string $docComment): bool;

}
