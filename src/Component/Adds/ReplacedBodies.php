<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;

// The bodies models replace (owner's ruling of 2026-11-27: a model stands in for the body it replaces): the index reads a
// first-party class's model as the class's code, and not the bodies it replaces.
interface ReplacedBodies
{

	// What the facts depend on: the set of models.
	public function digest(): string;

	// The methods a model replaces, by lower-cased `class::method`.

	/**
	 * @return array<string, true>
	 */
	public function replaced(): array;

	// The model files of the classes inside the paths, by file: the syntax tree with its class named as the modelled one.

	/**
	 * @param list<string> $paths
	 * @return array<string, array<Node>>
	 */
	public function firstPartyModels(array $paths): array;

}
