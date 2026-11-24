<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

/**
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
// The facts ComponentAdds judges, per first-party file in the order of their paths: syntactic, and for a file a worker
// analysed, refined by the types the analysis gave the expressions they were read from.
interface AddFacts
{

	/**
	 * @return list<Declaration>
	 */
	public function declarations(): array;

	/**
	 * @return array<string, string>
	 */
	public function encodedFacts(): array;

	// The sites each fact of a file was read at, a site the keys of its expressions; null where they are not known.

	/**
	 * @return list<list<list<string>>>|null
	 */
	public function sitesOf(string $file): ?array;

	// The classes of the objects an expression of a file may be (null where not known) and whether it may be a component.

	/**
	 * @return array{list<string>|string|null, bool}|null
	 */
	public function typeAt(string $file, string $key): ?array;

	public function release(): void;

}
