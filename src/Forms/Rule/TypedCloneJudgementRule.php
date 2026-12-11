<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_values;
use function count;
use function implode;
use function ksort;
use function sprintf;

/**
 * @implements Rule<CollectedDataNode>
 */
// The clone of a value of a final class whose construction attaches a form (FormCloneRule), judged once the run has the
// removals of every analysed file: certain where none may detach the form or a child between from an object of the
// class, possible naming the first removal that may. Reads only the collected data, so PHPStan may reuse its errors.
final class TypedCloneJudgementRule implements Rule
{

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
		$clones = $node->get(PendingTypedCloneCollector::class);
		if ($clones === []) {
			return [];
		}

		$removals = ClonedChildren::removals($node);
		ksort($clones);
		$errors = [];
		foreach ($clones as $file => $entries) {
			foreach ($entries as [$line, $described, $forms, $classes, $holders, $held, $tips]) {
				$sites = ClonedChildren::removedAt($removals, $holders, $held);

				$attached = sprintf(
					'A component-model container clones its attached children, and %s is attached on every path by the constructor of the final %s',
					implode(' or ', $forms),
					implode(' or ', $classes),
				);
				$key = $file . ':' . $line . ':' . $described;
				if ($sites === []) {
					$errors[$key] = RuleErrorBuilder::message(sprintf(
						'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
						$described,
						NotImplementedException::class,
					))
						->identifier('orisai.nette.forms.cloneNotSupported')
						->tip(
							$attached . ', and no analysed code may remove it; assumes code outside the analysed files, reflection and eval() neither remove it nor create the object without its constructor.'
							. ($tips === [] ? '' : ' ' . implode(' ', $tips)),
						)
						->file($file)
						->line($line)
						->build();

					continue;
				}

				$errors[$key] = RuleErrorBuilder::message(sprintf(
					'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier('orisai.nette.forms.possiblyCloneNotSupported')
					->tip(sprintf(
						'%s, but the code at %s%s may remove it.%s',
						$attached,
						$sites[0],
						count($sites) > 1 ? sprintf(' (and %d more)', count($sites) - 1) : '',
						$tips === [] ? '' : ' ' . implode(' ', $tips),
					))
					->file($file)
					->line($line)
					->build();
			}
		}

		return array_values($errors);
	}

}
