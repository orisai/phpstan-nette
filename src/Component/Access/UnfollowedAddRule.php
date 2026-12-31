<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_keys;
use function array_slice;
use function count;
use function implode;
use function ksort;
use function sort;
use function sprintf;

/**
 * An add to a component handed to the method under a name that is not constant, reported once whoever hands it over.
 *
 * @implements Rule<CollectedDataNode>
 */
final class UnfollowedAddRule implements Rule
{

	private const SHOWN = 3;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$guard->validate();
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$adds = [];
		foreach (SentText::decode($node->get(UnfollowedAddCollector::class)) as $sent) {
			foreach ($sent as [$file, $line, $adder, $giver, $start]) {
				$adds[$file][$line][$adder][$start][$giver] = true;
			}
		}

		ksort($adds);
		$errors = [];
		foreach ($adds as $file => $lines) {
			ksort($lines);
			foreach ($lines as $line => $adders) {
				ksort($adders);
				foreach ($adders as $adder => $starts) {
					$givers = $starts[Position::UNNAMED] ?? $starts[Position::EACH] ?? [];
					$errors[] = RuleErrorBuilder::message(sprintf(
						isset($starts[Position::UNNAMED])
							? '%s adds to a component handed to it that is of a name that is not constant, which the analysis does not follow.'
							: '%s adds to each component a loop hands to it, which the analysis does not follow.',
						$adder,
					))
						->identifier(AccessWording::PREFIX . 'changeNotFollowed')
						->tip(sprintf(
							'%s Handed over by %s.',
							OutsideActionRule::UNFOLLOWED_TIP,
							self::listed(array_keys($givers)),
						))
						->file($file)
						->line($line)
						->build();
				}
			}
		}

		return $errors;
	}

	/**
	 * @param list<string> $givers
	 */
	private static function listed(array $givers): string
	{
		sort($givers);

		return count($givers) > self::SHOWN
			? implode(', ', array_slice($givers, 0, self::SHOWN)) . ' and others'
			: implode(', ', $givers);
	}

}
