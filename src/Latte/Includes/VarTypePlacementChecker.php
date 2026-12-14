<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Declarations\VarTypePlacement;
use function array_map;
use function count;
use function implode;
use function in_array;
use function sprintf;

/**
 * Checks that a mid-file `{varType}` sits directly above the construct that binds its variable, modelled on
 * PHPStan's `WrongVariableNameInVarTagRule`.
 */
final class VarTypePlacementChecker
{

	public const MISPLACED_IDENTIFIER = 'orisai.nette.latte.varTypeMisplaced';

	public const DIFFERENT_VARIABLE_IDENTIFIER = 'orisai.nette.latte.varTypeDifferentVariable';

	public const VARIABLE_NOT_FOUND_IDENTIFIER = 'orisai.nette.latte.varTypeVariableNotFound';

	/**
	 * @return list<Diagnostic>
	 */
	public function check(Declarations $declarations): array
	{
		$diagnostics = [];
		foreach ($declarations->getVarTypePlacements() as $placement) {
			$diagnostic = $this->checkPlacement($placement);
			if ($diagnostic !== null) {
				$diagnostics[] = $diagnostic;
			}
		}

		return $diagnostics;
	}

	private function checkPlacement(VarTypePlacement $placement): ?Diagnostic
	{
		if ($placement->getAnchorKind() === null) {
			$tip = $placement->isNeverAssigned()
				? sprintf(
					'Variable $%s is never assigned in this template - move the {varType} above the'
					. ' first non-header tag to declare it as a parameter for the whole template instead.',
					$placement->getName(),
				)
				: null;

			return new Diagnostic(
				self::MISPLACED_IDENTIFIER,
				sprintf(
					'Mid-file {varType} for $%s must sit directly above an assignment to $%s, not above %s.',
					$placement->getName(),
					$placement->getName(),
					$placement->getAnchorLabel(),
				),
				$placement->getLine(),
				$tip,
			);
		}

		$bound = $placement->getBoundVariables();
		if ($bound === null || in_array($placement->getName(), $bound, true)) {
			return null;
		}

		// Silent for a name known before the tag, as upstream's `hasVariableType()` guard is.
		if ($placement->isKnownBeforeTag()) {
			return null;
		}

		if ($placement->getAnchorKind() === VarTypePlacement::ANCHOR_FOREACH) {
			return new Diagnostic(
				self::DIFFERENT_VARIABLE_IDENTIFIER,
				sprintf(
					'Variable $%s in {varType} does not match any variable in the foreach loop: %s',
					$placement->getName(),
					$this->listVariables($bound),
				),
				$placement->getLine(),
			);
		}

		if ($placement->getRunSize() === 1 && count($bound) === 1) {
			return new Diagnostic(
				self::DIFFERENT_VARIABLE_IDENTIFIER,
				sprintf(
					'Variable $%s in {varType} does not match assigned variable $%s.',
					$placement->getName(),
					$bound[0],
				),
				$placement->getLine(),
			);
		}

		return new Diagnostic(
			self::VARIABLE_NOT_FOUND_IDENTIFIER,
			sprintf('Variable $%s in {varType} does not exist.', $placement->getName()),
			$placement->getLine(),
		);
	}

	/**
	 * @param list<string> $names
	 */
	private function listVariables(array $names): string
	{
		return implode(', ', array_map(static fn (string $name): string => '$' . $name, $names));
	}

}
