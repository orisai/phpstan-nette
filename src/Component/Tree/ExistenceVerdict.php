<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function implode;
use function in_array;
use function sprintf;

/**
 * The findings of a read and of an existence check of a child in PHP, from the joined answer of the classes the
 * receiver may be: shared by the rule judging in the analysis and the one judging at the end of the run.
 */
final class ExistenceVerdict
{

	private function __construct()
	{
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 * @param list<string> $closedTips
	 */
	public static function read(
		string $name,
		string $owner,
		string $presence,
		array $reasons,
		bool $caught,
		?string $file = null,
		int $line = 0,
		?string $followUp = null,
		array $closedTips = []
	): ?IdentifierRuleError
	{
		$never = $presence === Certainty::NEVER && $reasons === [];
		// A read inside a try catching what a missing child throws handles the failure, unless it can never succeed.
		if ($presence === Certainty::HAPPENS || ($caught && !$never)) {
			return null;
		}

		$factory = ContainerLazyRead::factoryMethodFor(ComponentPath::split($name)[0]);
		$typed = in_array(ChildExistence::SUBCLASS, $reasons, true);
		$guard = "Check isset(\$container['$name']) before reading it"
			. ($typed ? ', or type the value as the subclass declaring it.' : '.');
		if ($never) {
			return self::at(
				RuleErrorBuilder::message(sprintf("Component '%s' does not exist on %s.", $name, $owner))
					->identifier('orisai.nette.component.noSuchComponent')
					->tip(
						($factory === null
							? 'Nette resolves no factory for a name not starting with a lowercase letter, and no path holds it here.'
							: sprintf('No path holds it here, and %s declares no %s().', $owner, $factory))
						. ($followUp === null ? '' : ' ' . ReadFollowUpNodeVisitor::tip($followUp))
						. ($closedTips === [] ? '' : ' ' . implode(' ', $closedTips)),
					),
				$file,
				$line,
			);
		}

		$why = $reasons === []
			? 'It is added on some paths only.'
			: 'The container may hold children the analysis does not name: ' . implode('; ', $reasons) . '.';

		return self::at(
			RuleErrorBuilder::message(sprintf("Component '%s' may not exist on %s.", $name, $owner))
				->identifier('orisai.nette.component.possiblyNoSuchComponent')
				->tip($why . ' ' . $guard),
			$file,
			$line,
		);
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 */
	public static function check(
		string $name,
		string $owner,
		string $spelling,
		string $presence,
		array $reasons,
		?string $file = null,
		int $line = 0
	): ?IdentifierRuleError
	{
		$exists = $presence === Certainty::HAPPENS;
		if (!$exists && ($presence !== Certainty::NEVER || $reasons !== [])) {
			return null;
		}

		return self::at(RuleErrorBuilder::message(
			sprintf(
				"Component '%s' in %s %s exists on %s.",
				$name,
				$spelling,
				$exists ? 'always' : 'never',
				$owner,
			),
		)
			->identifier('orisai.nette.component.constantExistenceCheck')
			->tip(
				$exists
					? 'The check runs the factory itself, so it holds the component afterwards on every path.'
					: 'No path holds it here, and no factory creates it.',
			), $file, $line);
	}

	/**
	 * @param RuleErrorBuilder<IdentifierRuleError> $builder
	 */
	private static function at(RuleErrorBuilder $builder, ?string $file, int $line): IdentifierRuleError
	{
		if ($file !== null) {
			$builder->file($file)->line($line);
		}

		return $builder->build();
	}

}
