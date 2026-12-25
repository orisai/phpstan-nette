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

	public const OPAQUE = 'orisai.nette.component.childReadOpaque';

	private function __construct()
	{
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 * @param list<string> $closedTips
	 * @param array{string, bool}|null $override the override of the component model's offsetGet() that is why the read is
	 *   not checked, and whether it gave the container read rather than reads the child; null for none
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
		array $closedTips = [],
		?array $override = null
	): ?IdentifierRuleError
	{
		$never = $presence === Certainty::NEVER && $reasons === [];
		// A read inside a try catching what a missing child throws handles the failure, unless it can never succeed.
		if ($presence === Certainty::HAPPENS || ($caught && !$never)) {
			return null;
		}

		if ($override !== null) {
			return self::overridden($name, $owner, $override, $file, $line);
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
	 * The finding of a read an override of the component model's offsetGet() keeps from being checked.
	 *
	 * @param array{string, bool} $override
	 */
	public static function overridden(
		string $name,
		string $owner,
		array $override,
		?string $file = null,
		int $line = 0
	): IdentifierRuleError
	{
		return self::at(
			RuleErrorBuilder::message(self::overriddenMessage($name, $owner, $override))
				->identifier(self::OPAQUE)
				->tip(self::overriddenTip($name, $override)),
			$file,
			$line,
		);
	}

	/**
	 * @param array{string, bool} $override
	 */
	public static function overriddenMessage(string $name, string $owner, array $override): string
	{
		return sprintf(
			$override[1]
				? "Component '%s' of %s is read from a component given by %s, which overrides the component model's: the read"
					. ' is not checked.'
				: "Component '%s' of %s is read through %s, which overrides the component model's: the read is not checked.",
			$name,
			$owner,
			$override[0],
		);
	}

	/**
	 * @param array{string, bool} $override
	 */
	public static function overriddenTip(string $name, array $override): string
	{
		return $override[1]
			? 'The component the tree holds there has no such child for certain, and the override may give another component.'
				. ' Read the container by getComponent(), which does not run the override, declare the class the override'
				. ' returns, or ignore the identifier where it gives the child.'
			: sprintf(
				'The component tree holds no such child for certain, and the override may give one. getComponent(\'%s\') '
					. 'does not run it and is checked; ignore the identifier where the override gives the child.',
				$name,
			);
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 * @param string|null $why the tip where neither a factory of the name nor a path decides
	 */
	public static function check(
		string $name,
		string $owner,
		string $spelling,
		string $presence,
		array $reasons,
		?string $file = null,
		int $line = 0,
		?string $why = null
	): ?IdentifierRuleError
	{
		$exists = $presence === Certainty::HAPPENS;
		if (!$exists && ($presence !== Certainty::NEVER || $reasons !== [])) {
			return null;
		}

		return self::at(RuleErrorBuilder::message(
			sprintf(
				"Component '%s' %s %s exists on %s.",
				$name,
				$spelling,
				$exists ? 'always' : 'never',
				$owner,
			),
		)
			->identifier('orisai.nette.component.constantExistenceCheck')
			->tip(
				$why ?? ($exists
					? 'The check runs the factory itself, so it holds the component afterwards on every path.'
					: 'No path holds it here, and no factory creates it.'),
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
