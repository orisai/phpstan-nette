<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\FileRuleError;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\LineRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\TipRuleError;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function ksort;
use function sprintf;
use function strtolower;

/**
 * @implements Rule<CollectedDataNode>
 */
// An inject member the containers do not set (docs/internals/dic.md#inject-members-the-container-does-not-set), judged
// at the end of the run: certain where the containers create objects of the class and none gets it, possible where some
// do not, or where no container creates one and first-party code does with `new` or createInstance().
final class InjectNotConfiguredRule implements Rule
{

	private const LISTED = 5;

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError&FileRuleError&LineRuleError&TipRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$declarations = $node->get(InjectDeclarationCollector::class);
		if ($declarations === []) {
			return [];
		}

		$instantiations = [];
		foreach ($node->get(InjectInstantiationCollector::class) as $file => $entries) {
			foreach ($entries as [$names, $where, $line]) {
				$instantiations[] = [$names, $where, $file, $line];
			}
		}

		ksort($declarations);
		$errors = [];
		foreach ($declarations as $file => $entries) {
			foreach ($entries as [$className, $members]) {
				$created = null;
				foreach ($members as [$kind, $name, $line, $status, $missing]) {
					if ($status === 'unseen') {
						$created ??= self::createdAt($className, $instantiations);
						if ($created === []) {
							continue;
						}

						$tip = sprintf(
							'No analysed container creates %s; it is created at %s, where nothing injects it.',
							$className,
							self::listed($created),
						);
						$message = '%s is marked to be injected, but %s is created where nothing may inject it.';
					} elseif ($status === 'some') {
						$tip = sprintf('Not injected by: %s.', self::listed($missing));
						$message = '%s is marked to be injected, but some services of %s may not be configured to inject.';
					} else {
						$tip = sprintf('Created without it by: %s.', self::listed($missing));
						$message = '%s is marked to be injected, but no service of %s is configured to inject.';
					}

					$member = $kind === 'm'
						? sprintf('Method %s::%s()', $className, $name)
						: sprintf('Property %s::$%s', $className, $name);
					$errors[] = RuleErrorBuilder::message(sprintf($message, $member, $className))
						->identifier(
							$status === 'none' ? 'orisai.nette.dic.injectNotConfigured' : 'orisai.nette.dic.possiblyInjectNotConfigured',
						)
						->file($file)
						->line($line)
						->tip($tip)
						->addTip(sprintf(
							'Set inject: true on the service or its generated factory, or add %s with inject: true to the decorator section.',
							$className,
						))
						->build();
				}
			}
		}

		return $errors;
	}

	/**
	 * @param list<array{list<string>, string, string, int}> $instantiations
	 * @return list<string>
	 */
	private static function createdAt(string $className, array $instantiations): array
	{
		$at = [];
		foreach ($instantiations as [$names, $where, $file, $line]) {
			if (in_array(strtolower($className), $names, true)) {
				$at[] = ($where !== '' ? $where . ' in ' : '') . $file . ':' . $line;
			}
		}

		return $at;
	}

	/**
	 * @param list<string> $items
	 */
	private static function listed(array $items): string
	{
		$listed = implode(', ', array_slice($items, 0, self::LISTED));

		return count($items) > self::LISTED ? $listed . ' and ' . (count($items) - self::LISTED) . ' more' : $listed;
	}

}
