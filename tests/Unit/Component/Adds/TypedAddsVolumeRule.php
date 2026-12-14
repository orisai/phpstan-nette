<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function basename;
use function count;
use function implode;
use function ksort;
use function sprintf;
use function strrpos;
use function substr;

/**
 * What each analysed file sends to the end of the run: the facts kept, the sites typed and the methods of each
 * declaration.
 *
 * @implements Rule<CollectedDataNode>
 */
final class TypedAddsVolumeRule implements Rule
{

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$types = [];
		foreach ($node->get(TypedAddsSiteCollector::class) as $file => $entries) {
			$types[basename($file)] = count($entries);
		}

		$lines = [];
		foreach ($node->get(TypedAddsCollector::class) as $file => [$data]) {
			$name = basename($file);
			if ($data === []) {
				$lines[$name] = sprintf('%s: nothing', $name);

				continue;
			}

			$declarations = [];
			foreach (TypedAddsCollector::decodeDeclarations($data[1]) as $declaration) {
				$declarations[] = sprintf(
					'%s(%s)',
					substr($declaration[1], (int) strrpos($declaration[1], '\\') + 1),
					implode(', ', $declaration[4]),
				);
			}

			$lines[$name] = sprintf(
				'%s: %d facts, %d types, %s',
				$name,
				$data[0] === '' ? 0 : count(ComponentAddIndex::decode($data[0])),
				$types[$name] ?? 0,
				implode(' ', $declarations),
			);
		}

		ksort($lines);
		$errors = [];
		foreach ($lines as $line) {
			$errors[] = RuleErrorBuilder::message($line)->identifier('test.typedAddsVolume')->build();
		}

		return $errors;
	}

}
