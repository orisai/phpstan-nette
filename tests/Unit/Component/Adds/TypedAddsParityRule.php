<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\CollectedAddFacts;
use OriPhpstan\Nette\Component\Adds\ComponentAdd;
use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function basename;
use function json_encode;
use function sprintf;
use const JSON_UNESCAPED_SLASHES;

/**
 * @implements Rule<CollectedDataNode>
 */
// Every reason the typed facts give for a pair is one the syntactic facts give at the same site; what the types remove is
// reported, and a reason only the typed facts give fails the parity.
final class TypedAddsParityRule implements Rule
{

	private ComponentAdds $adds;

	private ComponentAddIndex $index;

	/** @var list<array{string, string}> */
	private array $pairs;

	/**
	 * @param list<array{string, string}> $pairs
	 */
	public function __construct(ComponentAdds $adds, ComponentAddIndex $index, array $pairs)
	{
		$this->adds = $adds;
		$this->index = $index;
		$this->pairs = $pairs;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$syntactic = $this->adds->withFacts($this->index);
		$typed = $this->adds->withFacts(new CollectedAddFacts($this->index, $node, false));
		$errors = [];
		foreach ($this->pairs as [$class, $name]) {
			$syntacticSites = self::sites($syntactic->allReasons($class, $name));
			$typedSites = self::sites($typed->allReasons($class, $name));
			foreach ($syntacticSites as $reason) {
				$errors[] = RuleErrorBuilder::message(sprintf('syntactic: %s', $reason))
					->identifier('test.typedAdds')
					->build();
			}

			foreach ($typedSites as $site => $reason) {
				if (!isset($syntacticSites[$site])) {
					$errors[] = RuleErrorBuilder::message(sprintf('only typed: %s at %s', $reason, $site))
						->identifier('test.typedAdds')
						->build();
				} elseif ($syntacticSites[$site] !== $reason) {
					$errors[] = RuleErrorBuilder::message(sprintf('typed as: %s at %s', $reason, $site))
						->identifier('test.typedAdds')
						->build();
				}
			}

			foreach ($syntacticSites as $site => $reason) {
				if (!isset($typedSites[$site])) {
					$errors[] = RuleErrorBuilder::message(sprintf('removed: %s at %s', $reason, $site))
						->identifier('test.typedAdds')
						->build();
				}
			}
		}

		return $errors;
	}

	/**
	 * @param list<array{string, ComponentAdd|null}> $reasons
	 * @return array<string, string>
	 */
	private static function sites(array $reasons): array
	{
		$sites = [];
		foreach ($reasons as [$reason, $add]) {
			$site = $add === null
				? $reason
				: basename($add->getFile()) . ' ' . json_encode($add->toArray(), JSON_UNESCAPED_SLASHES);
			$sites[$site] = $reason;
		}

		return $sites;
	}

}
