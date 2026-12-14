<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Tree\ComponentRemovals;

/**
 * The facts ComponentAdds judges, per first-party file in the order of their paths: syntactic, and for a file a worker
 * analysed, refined by the types the analysis gave the expressions they were read from.
 *
 * @phpstan-import-type Declaration from DeclaredHierarchy
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type Resolved from ComponentAdds
 * @phpstan-import-type MethodSummary from ComponentAdds
 * @phpstan-import-type PendingProfile from ComponentAdds
 * @phpstan-import-type SubclassProfile from ComponentAdds
 * @phpstan-import-type FluentOverrides from ComponentAdds
 * @phpstan-import-type Argument from ComponentRemovals
 */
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

	/**
	 * @return list<list<list<string>>>|null the sites each fact of a file was read at, a site the keys of its
	 *   expressions; null where they are not known
	 */
	public function sitesOf(string $file): ?array;

	/**
	 * @return array{list<string>|string|null, bool}|null the classes of the objects an expression of a file may be (null
	 *   where not known) and whether it may be a component
	 */
	public function typeAt(string $file, string $key): ?array;

	/**
	 * @return list<Resolved|null>|null what the worker of a file resolved of each of its facts (null for a fact it left to
	 *   the end of the run), null for a file no worker analysed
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

	/**
	 * @return list<array{string, SubclassProfile|null}> the classes the files declare in the order of their paths, each
	 *   with what a worker read of it where it may be a subclass of a container, null where no worker read its file
	 */
	public function subclassCandidates(): array;

	/**
	 * @return list<array{string, FluentOverrides|null}> the classes the files declare, each with what a worker read of
	 *   the methods it overrides not to return `$this`, null where no worker read its file; a class a worker read
	 *   without such a method is left out
	 */
	public function fluentOverrides(): array;

	/**
	 * @return list<Resolved> what the classes using a trait declared in the file resolved of one of its facts
	 */
	public function traitResolutionsOf(string $file, string $key): array;

	/**
	 * @return array<string, list<array{Argument, string}>> the components the calls of the files a worker analysed give,
	 *   by `ComponentRemovals::argumentKey()`, each with the file of the call, in the order of the files and lines
	 */
	public function arguments(): array;

	/** Which objects the facts may act on, over the facts of every first-party file. */
	public function instances(): Instances;

	public function release(): void;

}
