<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function sprintf;

/**
 * @implements Rule<InClassNode>
 */
final class TemplatePropertyRule implements Rule
{

	public const UNINITIALIZED_IDENTIFIER = 'orisai.nette.latte.templatePropertyUninitialized';

	public const POSSIBLY_UNINITIALIZED_IDENTIFIER = 'orisai.nette.latte.templatePropertyPossiblyUninitialized';

	public const FACTORY_TYPE_ERROR_IDENTIFIER = 'orisai.nette.latte.templatePropertyFactoryTypeError';

	public const NOT_FOLLOWED_IDENTIFIER = 'orisai.nette.latte.templatePropertiesNotFollowed';

	private const NOTES = [
		TemplatePropertyJudge::NOTE_DYNAMIC_CLASS => [
			'Template properties of the template %s creates here are not checked: its class is not a constant.',
			'Pass a constant class (Foo::class) where the template is created, so the properties its class declares are'
			. ' judged; until then PHPStan\'s property.uninitialized stays on the template class.',
		],
		TemplatePropertyJudge::NOTE_HANDED_ON => [
			'Template properties of a template %s hands on are not checked: the analysis does not follow it where it is'
			. ' stored or passed.',
			'Render the template where it is created, or pass it to a method declaring its template class as the parameter'
			. ' type (the parameter type is then the contract its callers answer for); until then PHPStan\'s'
			. ' property.uninitialized stays on the template class.',
		],
		TemplatePropertyJudge::NOTE_PER_ACTION => [
			'Template properties of the per-action template classes of %s are not checked.',
			'The template class of each action is not judged against that action\'s render paths; one template class for the'
			. ' presenter is, and until then PHPStan\'s property.uninitialized stays on the per-action classes.',
		],
	];

	private TemplatePropertyStore $store;

	public function __construct(TemplatePropertyStore $store)
	{
		$this->store = $store;
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	/**
	 * @param InClassNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->store->isEnabled() || TemplatePath::is($scope->getFile())) {
			return [];
		}

		$class = $node->getClassReflection();
		if (!$class->isClass() || $class->isAnonymous()) {
			return [];
		}

		$name = $class->getName();
		$scope->trackValueDependency(TemplatePropertiesValueExtension::class, SentText::encode($name));
		$errors = [];
		foreach ($this->store->findingsAt($name) as $finding) {
			$line = $finding['line'] ?? $node->getStartLine();
			$renderer = $finding['renderer'];
			if ($finding['kind'] === TemplatePropertyStore::KIND_NOT_FOLLOWED) {
				/** @var TemplatePropertyJudge::NOTE_* $reason */
				$reason = $finding['property'];
				[$message, $tip] = self::NOTES[$reason];
				$errors[] = RuleErrorBuilder::message(sprintf($message, $finding['template']))
					->identifier(self::NOT_FOLLOWED_IDENTIFIER)
					->line($line)
					->tip($finding['tip'] === null ? $tip : $tip . ' ' . $finding['tip'])
					->build();

				continue;
			}

			if ($finding['kind'] === TemplatePropertyStore::KIND_TYPE_ERROR) {
				$errors[] = RuleErrorBuilder::message(sprintf(
					'Template property %s::$%s does not accept what the template factory assigns: creating the template of %s throws a TypeError.',
					$finding['template'],
					$finding['property'],
					$renderer,
				))
					->identifier(self::FACTORY_TYPE_ERROR_IDENTIFIER)
					->line($line)
					->tip((string) $finding['tip'])
					->build();

				continue;
			}

			if ($finding['kind'] === TemplatePropertyStore::KIND_UNATTACHED_RENDER) {
				$errors[] = RuleErrorBuilder::message(sprintf(
					'Template property %s::$%s is not assigned in this render of %s: the object rendered here is not attached'
					. ' to a presenter.',
					$finding['template'],
					$finding['property'],
					$renderer,
				))
					->identifier(self::UNINITIALIZED_IDENTIFIER)
					->line($line)
					->tip((string) $finding['tip'])
					->build();

				continue;
			}

			$error = RuleErrorBuilder::message($finding['certain']
				? sprintf(
					'Template property %s::$%s is not assigned on any render path of %s.',
					$finding['template'],
					$finding['property'],
					$renderer,
				)
				: sprintf(
					'Template property %s::$%s might not be assigned: render path %s does not always assign it.',
					$finding['template'],
					$finding['property'],
					$finding['path'],
				))
				->identifier(
					$finding['certain'] ? self::UNINITIALIZED_IDENTIFIER : self::POSSIBLY_UNINITIALIZED_IDENTIFIER,
				)
				->line($line);
			$tip = $finding['tip'];
			if (!$finding['certain'] && $finding['others'] > 0) {
				$tip = ($tip === null ? '' : $tip . ' ') . sprintf(
					'%d other render path%s of %s %s not always assign it either.',
					$finding['others'],
					$finding['others'] === 1 ? '' : 's',
					$renderer,
					$finding['others'] === 1 ? 'does' : 'do',
				);
			}

			if ($tip !== null) {
				$error->tip($tip);
			}

			$errors[] = $error->build();
		}

		return $errors;
	}

}
