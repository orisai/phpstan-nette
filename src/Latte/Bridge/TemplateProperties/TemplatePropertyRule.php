<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\TemplatePath;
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
		$findings = $this->store->findingsAt($name);
		if ($findings === [] && !$class->is(UiTemplate::class) && !$class->is(UiControl::class)) {
			return [];
		}

		$scope->trackValueDependency(TemplatePropertiesValueExtension::class, $name);
		$errors = [];
		foreach ($findings as $finding) {
			if ($finding['kind'] === TemplatePropertyStore::KIND_TYPE_ERROR) {
				$errors[] = RuleErrorBuilder::message(sprintf(
					'Template property %s::$%s does not accept what the template factory assigns: creating the template of %s throws a TypeError.',
					$finding['template'],
					$finding['property'],
					$name,
				))
					->identifier(self::FACTORY_TYPE_ERROR_IDENTIFIER)
					->line($node->getStartLine())
					->tip((string) $finding['tip'])
					->build();

				continue;
			}

			$error = RuleErrorBuilder::message($finding['certain']
				? sprintf(
					'Template property %s::$%s is not assigned on any render path of %s.',
					$finding['template'],
					$finding['property'],
					$name,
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
				->line($node->getStartLine());
			$tip = $finding['tip'];
			if (!$finding['certain'] && $finding['others'] > 0) {
				$tip = ($tip === null ? '' : $tip . ' ') . sprintf(
					'%d other render path%s of %s %s not always assign it either.',
					$finding['others'],
					$finding['others'] === 1 ? '' : 's',
					$name,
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
