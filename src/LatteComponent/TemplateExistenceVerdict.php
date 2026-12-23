<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function array_keys;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function sprintf;

/**
 * The finding of a template's read of a child of its renderers, from each renderer's answer and their join, in the
 * analysis and at the end of the run.
 */
final class TemplateExistenceVerdict
{

	private const MAX_RENDERERS = 3;

	private function __construct()
	{
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 * @param array<string, array{Certainty::*, list<string>}> $answers
	 * @param list<string> $closedTips
	 * @param array{string, bool}|null $override as of ExistenceVerdict::read()
	 * @param bool $possible whether only a tag computing its target may render the template
	 * @param bool $isForm whether the read is a `{form x}`
	 */
	public static function error(
		string $name,
		string $owner,
		string $presence,
		array $reasons,
		array $answers,
		string $variable,
		int $line,
		bool $caught,
		?string $tip = null,
		?string $file = null,
		array $closedTips = [],
		?array $override = null,
		bool $possible = false,
		bool $isForm = false
	): ?IdentifierRuleError
	{
		$never = $presence === Certainty::NEVER && $reasons === [] && !$possible;
		// A read inside {try} handles the failure, unless it can never succeed.
		if ($presence === Certainty::HAPPENS || ($caught && !$never)) {
			return null;
		}

		$provenance = $tip === null ? '' : "\n" . $tip;
		if ($override !== null) {
			return self::at(RuleErrorBuilder::message(ExistenceVerdict::overriddenMessage($name, $owner, $override))
				->identifier(ExistenceVerdict::OPAQUE)
				->tip(ExistenceVerdict::overriddenTip($name, $override) . $provenance)
				->line($line), $file);
		}

		$missing = [];
		$paths = false;
		foreach ($answers as $class => [$answered]) {
			if ($answered !== Certainty::HAPPENS) {
				$missing[] = $class;
			}

			$paths = $paths || $answered === Certainty::MAYBE;
		}

		$several = count($answers) > 1;
		if ($never) {
			return self::at(RuleErrorBuilder::message(sprintf("Component '%s' does not exist on %s.", $name, $owner))
				->identifier('orisai.nette.component.noSuchComponent')
				->tip(
					'No renderer of the template holds it, and none declares its factory.'
						. ($several ? ' The template is rendered by ' . self::listed(array_keys($answers)) . '.' : '')
						. ($closedTips === [] ? '' : ' ' . implode(' ', $closedTips))
						. $provenance,
				)
				->line($line), $file);
		}

		// The renderers lacking the child first, then what may add it to them.
		$why = [];
		if ($several && count($missing) < count($answers)) {
			$held = count($answers) - count($missing);
			$why[] = sprintf(
				'%d of the %d renderers of the template %s it; it is missing on %s.',
				$held,
				count($answers),
				$held === 1 ? 'holds' : 'hold',
				self::listed($missing),
			);
		} elseif ($several) {
			$why[] = sprintf(
				'None of the %d renderers of the template, %s, declares its factory.',
				count($answers),
				self::listed(array_keys($answers)),
			);
		}

		if ($reasons !== []) {
			$why[] = ($several ? 'Something else may add it there: ' : 'The container may hold children the analysis does not name: ')
				. implode('; ', $reasons) . '.';
		} elseif ($paths) {
			$why[] = 'It is added on some paths only.';
		}

		if ($possible) {
			$why[] = TemplateEdgeIndex::POSSIBLE_TIP;
		}

		if ($isForm) {
			$why[] = 'The names in the form are checked only on the renderers holding it.';
		}

		$typed = in_array(ChildExistence::SUBCLASS, $reasons, true);
		$why[] = sprintf("Check {ifset \$%s['%s']} before reading it", $variable, $name)
			. ($typed ? ', or type the value as the subclass declaring it.' : '.');

		return self::at(RuleErrorBuilder::message(sprintf("Component '%s' may not exist on %s.", $name, $owner))
			->identifier('orisai.nette.component.possiblyNoSuchComponent')
			->tip(implode(' ', $why) . $provenance)
			->line($line), $file);
	}

	/**
	 * @param RuleErrorBuilder<IdentifierRuleError> $builder
	 */
	private static function at(RuleErrorBuilder $builder, ?string $file): IdentifierRuleError
	{
		if ($file !== null) {
			$builder->file($file);
		}

		return $builder->build();
	}

	/**
	 * @param list<string> $classes
	 */
	private static function listed(array $classes): string
	{
		$shown = array_slice($classes, 0, self::MAX_RENDERERS);
		$more = count($classes) - count($shown);

		return implode(', ', $shown) . ($more > 0 ? sprintf(' and %d other%s', $more, $more === 1 ? '' : 's') : '');
	}

}
