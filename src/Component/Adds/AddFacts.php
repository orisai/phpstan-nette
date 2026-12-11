<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Tree\ComponentRemovals;

/**
 * @phpstan-import-type Declaration from DeclaredHierarchy
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type Resolved from ComponentAdds
 * @phpstan-import-type MethodSummary from ComponentAdds
 * @phpstan-import-type PendingProfile from ComponentAdds
 * @phpstan-import-type SubclassProfile from ComponentAdds
 * @phpstan-import-type FluentOverrides from ComponentAdds
 * @phpstan-import-type Argument from ComponentRemovals
 */
// The facts ComponentAdds judges, per first-party file in the order of their paths: syntactic, and for a file a worker
// analysed, refined by the types the analysis gave the expressions they were read from.
interface AddFacts
{

	/**
	 * @return array<string, list<Declaration>>
	 */
	public function declarationsByFile(): array;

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

	// What the worker of a file resolved of each of its facts (null for a fact it left to the end of the run), null for
	// a file no worker analysed.

	/**
	 * @return list<Resolved|null>|null
	 */
	public function resolvedOf(string $file): ?array;

	/**
	 * @return Profile|null
	 */
	public function profile(string $className): ?array;

	/**
	 * @return PendingProfile|null
	 */
	public function pendingProfile(string $className): ?array;

	/**
	 * @return MethodSummary|null
	 */
	public function methodSummary(string $className, string $method): ?array;

	// The classes the files declare in the order of their paths, each with what a worker read of it where it may be a
	// subclass of a container, null where no worker read its file.

	/**
	 * @return list<array{string, SubclassProfile|null}>
	 */
	public function subclassCandidates(): array;

	// The classes the files declare, each with what a worker read of the methods it overrides not to return `$this`
	// (ComponentAdds::fluentOverridesOf()), null where no worker read its file; a class a worker read without such a
	// method is left out.

	/**
	 * @return list<array{string, FluentOverrides|null}>
	 */
	public function fluentOverrides(): array;

	// What the classes using a trait declared in the file resolved of one of its facts (ComponentAdds::traitResolutions()).

	/**
	 * @return list<Resolved>
	 */
	public function traitResolutionsOf(string $file, string $key): array;

	// The components the calls of the files a worker analysed give, by the callee and the position
	// (ComponentRemovals::argumentKey()), each with the file of the call, in the order of the files and lines.

	/**
	 * @return array<string, list<array{Argument, string}>>
	 */
	public function arguments(): array;

	// Which objects the facts may act on, over the facts of every first-party file (Instances).
	public function instances(): Instances;

	public function release(): void;

}
