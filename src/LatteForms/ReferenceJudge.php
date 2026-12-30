<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_unique;
use function array_values;
use function implode;
use function sort;
use const SORT_STRING;

/**
 * Judges a reference against every form it may find open: certain where each of them says so, else a possible
 * finding naming the others.
 *
 * @phpstan-type Group array{form: OpenedForm, forms: list<ResolvedForm>, unresolved: list<string>, reference: ControlReference, rowsProven: bool}
 * @phpstan-type Other array{formName: string, renderers: list<string>, present: bool}
 * @phpstan-type Outcome array{kind: self::ABSENT|self::MISMATCH|self::PENDING|self::POSSIBLY, formName: string, byName: bool, reference: ControlReference, renderers: list<string>, questions: list<array{string, string, string}>, mismatch: Mismatch|null, evidence: Evidence|null, partly: list<array{ShapeOrigin, string, string|null}>, others: list<Other>, chosenAtRuntime: bool, possible: bool, override: array{string, string, bool, bool}|null}
 * @phpstan-import-type Mismatch from MacroVerdict
 * @phpstan-import-type Evidence from MacroVerdict
 */
final class ReferenceJudge
{

	public const ABSENT = 'absent';

	public const MISMATCH = 'mismatch';

	/** Absent from every form, some open only for what code outside the building method adds. */
	public const PENDING = 'pending';

	public const POSSIBLY = 'possibly';

	private FormPairing $pairing;

	private MacroVerdict $verdict;

	/** @var array<string, array<int, array{string, list<ResolvedForm>}>> */
	private array $values = [];

	public function __construct(FormPairing $pairing, MacroVerdict $verdict)
	{
		$this->pairing = $pairing;
		$this->verdict = $verdict;
	}

	/**
	 * @param array<string, array<int, array{string, list<ResolvedForm>}>> $values template => line => the value of the `{form $form}` there and the forms it may be
	 */
	public function withValues(array $values): self
	{
		$judge = clone $this;
		$judge->values = $values;

		return $judge;
	}

	/**
	 * What the form is: for one opened by its name, on each renderer.
	 *
	 * @return array{OpenedForm, list<ResolvedForm>, list<string>} the form as findings name it, what it resolves to, and the renderers it is not resolved on
	 */
	public function resolve(OpenedForm $form): array
	{
		$line = $form->getValueLine();
		if ($line !== null) {
			$value = $this->values[$form->getTemplate()][$line] ?? null;

			return $value === null ? [$form, [], []] : [$form->named($value[0]), $value[1], []];
		}

		return [
			$form,
			$this->pairing->formsFor($form->getTemplate(), $form->getFormName(), $form->isOfPossibleRenderers()),
			$this->pairing->unresolvedRenderers(
				$form->getTemplate(),
				$form->getFormName(),
				$form->isOfPossibleRenderers(),
			),
		];
	}

	/**
	 * One finding where an override of offsetGet() may give another component than the forms hold.
	 *
	 * @param array<string, array<int, array<string, bool>>>|null $rowKeyLines template => line => name pattern => whether every value of it is a row key; null for every one
	 * @param list<ExistenceProof> $proofs what the checks around the reference prove
	 * @param list<ExistenceProof> $passed what the reads before the reference prove
	 * @return list<Outcome>
	 */
	public function judge(
		string $template,
		OpenedForms $opened,
		ControlReference $reference,
		?array $rowKeyLines,
		array $proofs = [],
		array $passed = []
	): array
	{
		if ($reference->getName() === null) {
			return [];
		}

		$every = $this->groups($template, $opened, $reference, $rowKeyLines, $proofs, $passed);
		$groups = $this->judged($every);
		$partly = $this->partly(array_diff_key($every, $groups));
		$known = array_filter($groups, static fn (array $group): bool => !$group['form']->isPossible());
		$certain = [];
		$all = $known !== [] && !$opened->isChosenAtRuntime();
		foreach ($groups as $path => $group) {
			$outcome = $this->certain($group);
			if ($outcome !== null) {
				$certain[$path] = $outcome;
			} elseif (isset($known[$path]) && !$this->leaves($group)) {
				$all = false;
			}
		}

		if ($all) {
			return [...$this->withOverride(array_values(array_intersect_key($certain, $known)), $known), ...$partly];
		}

		$outcomes = [];
		foreach ($groups as $path => $group) {
			if (isset($certain[$path])) {
				$outcome = $certain[$path];
				$outcome['others'] = $this->others($groups, $path);
				$outcome['chosenAtRuntime'] = $opened->isChosenAtRuntime();
				$outcome['possible'] = $group['form']->isPossible();
				$outcomes[] = $outcome;

				continue;
			}

			$outcomes = [...$outcomes, ...$this->possibly($group)];
		}

		return [...$this->withOverride($outcomes, $groups), ...$partly];
	}

	/**
	 * The findings of the references a check the template cannot prove to be of the form guards: it hides a component no
	 * form holds, never one a form holds on some paths only.
	 *
	 * @param array<string, Group> $groups
	 * @return list<Outcome>
	 */
	private function partly(array $groups): array
	{
		$outcomes = [];
		foreach ($groups as $group) {
			if (!$group['reference']->isGuarded()) {
				continue;
			}

			$group['reference'] = $group['reference']->asUnguarded();
			foreach ($group['forms'] as $form) {
				$walk = $form->walk(
					$group['reference']->getContainerPath(),
					(string) $group['reference']->getName(),
					$group['rowsProven'],
					$group['reference']->getProofsAndPassed(),
				);
				if ($walk[0] !== ResolvedForm::WALK_PARTLY) {
					continue;
				}

				foreach ($this->possibly($group) as $outcome) {
					if ($outcome['mismatch'] === null) {
						$outcomes[] = $outcome;
					}
				}

				break;
			}
		}

		return $outcomes;
	}

	/**
	 * @param Group $group
	 * @return list<Outcome>
	 */
	private function possibly(array $group): array
	{
		$possibly = $this->verdict->possibly(
			$group['forms'],
			$group['unresolved'],
			$group['reference'],
			$group['rowsProven'],
			$group['form']->getValueLine() === null,
		);
		$outcomes = [];
		foreach ($possibly as $found) {
			$outcome = self::outcome(self::POSSIBLY, $group, $found[1]['renderers']);
			$outcome['evidence'] = $found[1];
			$outcome['mismatch'] = $found[2] ?? null;
			foreach ($outcome['mismatch'] === null ? $group['forms'] : [] as $form) {
				$partly = $form->partlyHeld(
					$group['reference']->getContainerPath(),
					(string) $group['reference']->getName(),
					$group['reference']->getProofsAndPassed(),
				);
				if ($partly !== null) {
					$outcome['partly'][] = $partly;
				}
			}

			$outcomes[] = $outcome;
		}

		return $outcomes;
	}

	/**
	 * The override of offsetGet() that may give the reference another component than the forms hold.
	 *
	 * @param array<string, array<int, array<string, bool>>>|null $rowKeyLines
	 * @return array{string, string, bool, bool}|null as of MacroVerdict::overrideOf()
	 */
	public function overrideOf(
		string $template,
		OpenedForms $opened,
		ControlReference $reference,
		?array $rowKeyLines
	): ?array
	{
		return $this->overrideIn(self::unguarded($this->groups($template, $opened, $reference, $rowKeyLines)));
	}

	/**
	 * @param array<string, Group> $groups
	 * @return array{string, string, bool, bool}|null as of MacroVerdict::overrideOf()
	 */
	private function overrideIn(array $groups): ?array
	{
		$ofSubclass = null;
		foreach ($groups as $group) {
			$override = $this->verdict->overrideOf(
				$group['forms'],
				$group['reference'],
				$group['rowsProven'],
				$group['unresolved'],
			);
			if ($override === null || $this->leaves($group)) {
				continue;
			}

			if (!$override[3]) {
				return $override;
			}

			$ofSubclass ??= $override;
		}

		return $ofSubclass;
	}

	/**
	 * @param list<Outcome> $outcomes
	 * @param array<string, Group> $groups
	 * @return list<Outcome>
	 */
	private function withOverride(array $outcomes, array $groups): array
	{
		$judged = false;
		foreach ($outcomes as $outcome) {
			$judged = $judged || !self::isPending($outcome);
		}

		// What is judged at the end of the run asks for the override there: the aggregate rule reflects no class for it.
		$override = $judged ? $this->overrideIn($groups) : null;
		if ($override === null) {
			return $outcomes;
		}

		$first = $outcomes[0];
		$first['override'] = $override;

		return [$first];
	}

	/**
	 * Whether a container named by no constant around the reference keeps it unjudged on some form.
	 *
	 * @param array<string, array<int, array<string, bool>>> $rowKeyLines
	 */
	public function isInDynamicContainer(
		string $template,
		OpenedForms $opened,
		ControlReference $reference,
		array $rowKeyLines
	): bool
	{
		$name = $reference->getName();
		if ($name === null || ComponentNameSyntax::hasDynamicSegment($name)) {
			return false;
		}

		foreach ($this->groups($template, $opened, $reference, $rowKeyLines) as $group) {
			$containerPath = $group['reference']->getContainerPath();
			if (
				$group['reference']->isGuarded()
				|| !ComponentNameSyntax::hasDynamicSegment(implode('-', $containerPath))
			) {
				continue;
			}

			foreach ($group['forms'] as $form) {
				if ($form->walk($containerPath, $name, $group['rowsProven'])[0] === ResolvedForm::LOOKUP_UNRESOLVED) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The forms the reference may find open, those of one form at one path together, apart where a check guards it.
	 *
	 * @param array<string, array<int, array<string, bool>>>|null $rowKeyLines
	 * @param list<ExistenceProof> $proofs
	 * @param list<ExistenceProof> $passed
	 * @return array<string, Group>
	 */
	public function groups(
		string $template,
		OpenedForms $opened,
		ControlReference $reference,
		?array $rowKeyLines,
		array $proofs = [],
		array $passed = []
	): array
	{
		$groups = [];
		foreach ($opened->getForms() as $form) {
			[$form, $forms, $unresolved] = $this->resolve($form);
			if ($forms === []) {
				continue;
			}

			$resolved = $form->resolve($reference, $proofs, $passed);
			$path = $form->path()
				. "\0" . $resolved->provenDepth()
				. ($resolved->isGuarded() ? "\0guarded" : '')
				. ($form->isPossible() ? "\0possible" : '');
			$rowsProven = $rowKeyLines === null || self::rowsProven($template, $form, $reference, $rowKeyLines);
			if (!isset($groups[$path])) {
				$groups[$path] = [
					'form' => $form,
					'forms' => $forms,
					'unresolved' => $unresolved,
					'reference' => $resolved,
					'rowsProven' => $rowsProven,
				];

				continue;
			}

			$group = $groups[$path];
			foreach ($forms as $other) {
				foreach ($group['forms'] as $known) {
					if ($known->isSame($other)) {
						continue 2;
					}
				}

				$group['forms'][] = $other;
			}

			$group['unresolved'] = array_values(array_unique([...$group['unresolved'], ...$unresolved]));
			$group['rowsProven'] = $group['rowsProven'] && $rowsProven;
			$groups[$path] = $group;
		}

		return $groups;
	}

	/**
	 * The groups a missing component fails on: a place checking the component first says nothing of the others.
	 *
	 * @param array<string, Group> $groups
	 * @return array<string, Group>
	 */
	private static function unguarded(array $groups): array
	{
		return array_filter($groups, static fn (array $group): bool => !$group['reference']->isGuarded());
	}

	/**
	 * The groups a missing component fails on, and those of a checked one of the wrong kind, which the check proves only
	 * to exist.
	 *
	 * @param array<string, Group> $groups
	 * @return array<string, Group>
	 */
	private function judged(array $groups): array
	{
		$judged = [];
		foreach ($groups as $path => $group) {
			if ($group['reference']->isGuarded()) {
				$group['reference'] = $group['reference']->asUnguarded();
				$outcome = $this->certain($group);
				if ($outcome === null || $outcome['kind'] !== self::MISMATCH) {
					continue;
				}
			}

			$judged[$path] = $group;
		}

		return $judged;
	}

	/**
	 * @param Group $group
	 * @return Outcome|null
	 */
	private function certain(array $group): ?array
	{
		$name = $group['reference']->getName();
		if ($group['unresolved'] !== [] || $name === null) {
			return null;
		}

		$verdict = $this->verdict->of($group['forms'], $group['reference'], $group['rowsProven']);
		if ($verdict !== null) {
			if ($verdict[0] === MacroVerdict::ABSENT) {
				return self::outcome(self::ABSENT, $group, $verdict[1]);
			}

			$outcome = self::outcome(self::MISMATCH, $group, $verdict[1]['renderers']);
			$outcome['mismatch'] = $verdict[1];

			return $outcome;
		}

		// No object of the component tree is known of a value, so nothing decides at the end of the run.
		$absence = $group['form']->getValueLine() !== null || $group['reference']->isProven() ? null : AbsenceJoin::of(
			$group['forms'],
			$group['reference']->getContainerPath(),
			$name,
			$group['rowsProven'],
		);
		if ($absence === null) {
			return null;
		}

		$outcome = self::outcome(self::PENDING, $group, $absence[0]);
		$outcome['questions'] = $absence[1];

		return $outcome;
	}

	/**
	 * Whether the containers around the reference leave every form of the group, so the tag naming the container
	 * answers for it.
	 *
	 * @param Group $group
	 */
	private function leaves(array $group): bool
	{
		$containerPath = $group['reference']->getContainerPath();
		$name = $group['reference']->getName();
		foreach ($group['forms'] as $form) {
			$walk = $form->walk($containerPath, (string) $name, $group['rowsProven']);
			if ($walk[0] !== ResolvedForm::LOOKUP_ABSENT || !ResolvedForm::leavesAt($walk, $containerPath)) {
				return false;
			}
		}

		return $group['unresolved'] === [];
	}

	/**
	 * The other forms open at the place, with whether each holds the name.
	 *
	 * @param array<string, Group> $groups
	 * @return list<Other>
	 */
	private function others(array $groups, string $path): array
	{
		$others = [];
		foreach ($groups as $other => $group) {
			if ($other === $path) {
				continue;
			}

			$renderers = [];
			$present = $group['unresolved'] === [];
			foreach ($group['forms'] as $form) {
				$renderers[] = $form->getRendererClass();
				$walk = $form->walk(
					$group['reference']->getContainerPath(),
					(string) $group['reference']->getName(),
					$group['rowsProven'],
				);
				$present = $present && $walk[0] === ResolvedForm::LOOKUP_PRESENT;
			}

			$renderers = array_values(array_unique([...$renderers, ...$group['unresolved']]));
			sort($renderers, SORT_STRING);
			$others[] = [
				'formName' => $group['form']->getFormName(),
				'renderers' => $renderers,
				'present' => $present,
			];
		}

		return $others;
	}

	/**
	 * Whether the outcome is judged at the end of the run.
	 *
	 * @param Outcome $outcome
	 */
	public static function isPending(array $outcome): bool
	{
		return $outcome['kind'] === self::PENDING
			&& $outcome['override'] === null
			&& $outcome['others'] === []
			&& !self::isPossible($outcome);
	}

	/**
	 * Whether another template or block than the one of the reference may be the one rendered.
	 *
	 * @param Outcome $outcome
	 */
	public static function isPossible(array $outcome): bool
	{
		return $outcome['chosenAtRuntime'] || $outcome['possible'];
	}

	/**
	 * @param self::ABSENT|self::MISMATCH|self::PENDING|self::POSSIBLY $kind
	 * @param Group $group
	 * @param list<string> $renderers
	 * @return Outcome
	 */
	private static function outcome(string $kind, array $group, array $renderers): array
	{
		return [
			'kind' => $kind,
			'formName' => $group['form']->getFormName(),
			'byName' => $group['form']->getValueLine() === null,
			'reference' => $group['reference'],
			'renderers' => $renderers,
			'questions' => [],
			'mismatch' => null,
			'evidence' => null,
			'partly' => [],
			'others' => [],
			'chosenAtRuntime' => false,
			'possible' => false,
			'override' => null,
		];
	}

	/**
	 * @param array<string, array<int, array<string, bool>>> $rowKeyLines
	 */
	private static function rowsProven(
		string $template,
		OpenedForm $form,
		ControlReference $reference,
		array $rowKeyLines
	): bool
	{
		$names = $form->getDynamicNames();
		foreach ($reference->getDynamicNames() as [$line, $pattern]) {
			$names[] = [$template, $line, $pattern];
		}

		foreach ($names as [$file, $line, $pattern]) {
			if (!($rowKeyLines[$file][$line][$pattern] ?? false)) {
				return false;
			}
		}

		return true;
	}

}
