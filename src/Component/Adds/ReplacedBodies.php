<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;

/**
 * The bodies models replace: the index reads a first-party class's model as the class's code, and not the bodies it
 * replaces.
 */
interface ReplacedBodies
{

	/** What the facts depend on: the set of models. */
	public function digest(): string;

	/**
	 * @return array<string, true> the methods a model replaces, by lower-cased `class::method`
	 */
	public function replaced(): array;

	/**
	 * The model files of the classes inside the paths.
	 *
	 * @param list<string> $paths
	 * @return array<string, array<Node>> by file, the syntax tree with its class named as the modelled one
	 */
	public function firstPartyModels(array $paths): array;

}
