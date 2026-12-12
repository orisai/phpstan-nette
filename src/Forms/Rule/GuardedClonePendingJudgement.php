<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Adds\ComponentAdd;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use PHPStan\Rules\RuleErrorBuilder;
use function array_keys;
use function array_unique;
use function array_values;
use function assert;
use function implode;
use function in_array;
use function serialize;
use function sprintf;
use function usort;

/**
 * @phpstan-import-type PendingGuardedClone from PendingGuardedCloneCollector
 */
// The clones of `$this` waiting on a name (FormCloneRule), judged once the run has the adds of every file: a name is a
// form for certain where every add the analysed code may make under it to an object of the class adds an object of a
// forms container class keeping nette/forms' __clone() created there, its factory's forms decided in the analysis; the
// clone throws where each path reaching it has a name so proven or a form the trace holds, else it stays possible.
final class GuardedClonePendingJudgement implements PendingJudgement
{

	public function collectorType(): string
	{
		return PendingGuardedCloneCollector::class;
	}

	public function judge(string $file, array $entries, ChildAdds $adds): array
	{
		assert($adds instanceof ComponentAdds);
		/** @var list<PendingGuardedClone> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			$key = serialize($entry);
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			[$line, $described, $paths, $names, $tips, $possible] = $entry;
			$proven = [];
			$forms = [];
			$used = [];
			foreach ($paths as $alternatives) {
				$chosen = null;
				foreach ($alternatives as $alternative) {
					$name = $alternative[0];
					if ($name !== null) {
						[$classes, , $judged] = $names[$name];
						$proven[$name] ??= self::onlyForms($adds, $classes, $name, $judged);
					}

					if ($name === null || $proven[$name]) {
						$chosen = $alternative;

						break;
					}
				}

				if ($chosen === null) {
					$forms = null;

					break;
				}

				$forms = [...$forms, ...$chosen[1]];
				if ($chosen[0] !== null) {
					$used[$chosen[0]] = true;
					$forms = [...$forms, ...$names[$chosen[0]][1]];
				}
			}

			if ($forms === null) {
				if ($possible) {
					$errors[] = RuleErrorBuilder::message(sprintf(
						'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
						$described,
						NotImplementedException::class,
					))
						->identifier('orisai.nette.forms.possiblyCloneNotSupported')
						->tip(
							'A component-model container clones its attached children, and a form may be one of them.',
						)
						->file($file)
						->line($line)
						->build();
				}

				continue;
			}

			$quoted = [];
			foreach (array_keys($used) as $name) {
				$quoted[] = "'" . $name . "'";
			}

			$tip = sprintf(
				'A component-model container clones its attached children, and %s is attached to it here on every path',
				implode(' or ', array_values(array_unique($forms))),
			);
			$errors[] = RuleErrorBuilder::message(sprintf(
				'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
				$described,
				NotImplementedException::class,
			))
				->identifier('orisai.nette.forms.cloneNotSupported')
				->tip(
					($quoted === []
						? $tip . '.'
						: sprintf(
							'%s: every component it may hold under %s is a form (what its factory creates and the analysed code adds there); assumes code outside the analysed files adds nothing there.',
							$tip,
							implode(' and ', $quoted),
						))
					. ($tips === [] ? '' : ' ' . implode(' ', $tips)),
				)
				->file($file)
				->line($line)
				->build();
		}

		return $errors;
	}

	// Every add of the analysed code that may give an object of the classes a child of the name adds a form created
	// there; a subclass declaring the factory is no reason where the analysis judged its factory.

	/**
	 * @param list<string> $classes
	 * @param list<string> $judged
	 */
	private static function onlyForms(ComponentAdds $adds, array $classes, string $name, array $judged): bool
	{
		foreach ($classes as $className) {
			if (!self::onlyFormsOf($adds, $className, $name, $judged)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param list<string> $judged
	 */
	private static function onlyFormsOf(ComponentAdds $adds, string $className, string $name, array $judged): bool
	{
		foreach ($adds->allReasons($className, $name) as [$reason, $add]) {
			if ($add === null && in_array($reason, $judged, true)) {
				continue;
			}

			if (
				$add === null
				|| $add->getKind() !== ComponentAdd::ADD
				|| !in_array($name, $add->getName(), true)
				|| $add->getValue() === []
			) {
				return false;
			}

			foreach ($add->getValue() as $class) {
				$reflection = $adds->reflectedClass($class);
				if (
					$reflection === null
					|| !$reflection->is(Container::class)
					|| !$reflection->hasNativeMethod('__clone')
					|| $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName() !== Container::class
				) {
					return false;
				}
			}
		}

		return true;
	}

}
