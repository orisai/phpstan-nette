<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Contradictions\ContradictedDeclarations;
use OriPhpstan\Nette\Latte\Contradictions\Contradiction;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_column;
use function array_slice;
use function count;
use function sprintf;

/**
 * Reports a declaration of a template variable that does not accept what PHP code renders the template with.
 *
 * @implements Rule<FileNode>
 */
final class RenderTypeMismatchRule implements Rule
{

	public const MISMATCH = 'orisai.nette.latte.renderTypeMismatch';

	public const POSSIBLE_MISMATCH = 'orisai.nette.latte.renderPossibleTypeMismatch';

	private const MAX_NAMED = 3;

	private bool $enabled;

	private ContradictedDeclarations $declarations;

	public function __construct(ConfigurationGuard $guard, ContradictedDeclarations $declarations)
	{
		$guard->validate();
		$this->enabled = $guard->isLatteEnabled();
		$this->declarations = $declarations;
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$file = $scope->getFile();
		if (!$this->enabled || !TemplatePath::is($file)) {
			return [];
		}

		foreach ($this->declarations->classesOf($file) as $class) {
			$scope->trackClassDependency($class);
		}

		$errors = [];
		foreach ($this->declarations->of($file) as $contradiction) {
			$errors[] = self::error($contradiction);
		}

		return $errors;
	}

	private static function error(Contradiction $contradiction): IdentifierRuleError
	{
		$declared = $contradiction->getDeclared();
		$refused = $contradiction->getRefused();
		$fitting = $contradiction->getFitting();
		$type = TypeCombinator::union(...array_column($refused, 'type'));
		$level = VerbosityLevel::getRecommendedLevelByType($declared, $type);
		$certain = $contradiction->isCertain();
		$builder = RuleErrorBuilder::message(sprintf(
			$certain ? '%s (%s) does not accept %s.' : '%s (%s) might not accept %s.',
			$contradiction->getSubject(),
			$declared->describe($level),
			$type->describe($level),
		))
			->identifier($certain ? self::MISMATCH : self::POSSIBLE_MISMATCH)
			->line($contradiction->getLine());
		foreach (array_slice($refused, 0, self::MAX_NAMED) as $value) {
			$builder->addTip(sprintf('It gets %s from %s.', $value['type']->describe($level), $value['from']));
		}

		if (count($refused) > self::MAX_NAMED) {
			$builder->addTip(sprintf('And from %d more.', count($refused) - self::MAX_NAMED));
		}

		if ($fitting !== []) {
			$builder->addTip(sprintf(
				'It gets %s, which it accepts, from %s.',
				$fitting[0]['type']->describe($level),
				$fitting[0]['from'],
			));
		}

		return $builder->build();
	}

}
