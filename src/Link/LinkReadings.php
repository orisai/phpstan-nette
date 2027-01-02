<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function array_fill_keys;
use function array_keys;
use function is_array;
use function strpos;
use function ucfirst;

/**
 * Judges a link in every reading it may have: each destination, linking class and container; a finding of every reading
 * is certain.
 */
final class LinkReadings
{

	public const PREFIX = 'orisai.nette.link.';

	private LinkJudge $judge;

	private PresenterMappings $mappings;

	public function __construct(LinkJudge $judge, PresenterMappings $mappings)
	{
		$this->judge = $judge;
		$this->mappings = $mappings;
	}

	/**
	 * @param non-empty-list<array{LinkContext::*, ClassReflection|null}> $readers the linking classes, each with the
	 *                                                                        context it links in
	 * @param list<string> $destinations
	 * @param bool $test whether the call only compares the destination with the current request
	 * @param Scope&DependencyTracker $scope
	 * @param string|null $unparsed the method taking the destination, where it does not parse its URL parts
	 * @param string|null $possible why the readers may be none of the link
	 * @param list<string> $destinationAssumptions the tips of the closed project the destinations rest on
	 * @return list<IdentifierRuleError>
	 */
	public function judge(
		Node $node,
		array $readers,
		array $destinations,
		LinkArguments $arguments,
		bool $test,
		Scope $scope,
		?string $unparsed = null,
		?string $possible = null,
		array $destinationAssumptions = []
	): array
	{
		$mappings = $this->mappings->get() ?? [null];
		$readings = 0;
		$kindCounts = [];
		$findings = [];
		$assumptions = [];
		$runtimeClasses = [];
		$unjudged = [];
		$named = [];
		foreach ($destinations as $destination) {
			foreach ($readers as [$context, $class]) {
				foreach ($mappings as $mapping) {
					$judged = $this->judge->judge(
						$context,
						$class,
						$destination,
						$arguments,
						$mapping,
						$test,
						$scope,
						false,
						$unparsed,
					);
					$readingsOf = [[$judged, null, $class === null ? '' : $class->getName()]];
					if (
						$judged instanceof UnjudgedReading
						&& $judged->getKind() === UnjudgedReading::LINKING_CLASS
						&& $class !== null
					) {
						$name = $class->getName();
						$runtimeClasses[$name] ??= $this->judge->runtimeClasses($class, $scope);
						if (!is_array($runtimeClasses[$name])) {
							$readingsOf = [[$judged->because($runtimeClasses[$name]), null, $name]];
						} else {
							[$classes, $assumption] = $runtimeClasses[$name];
							$readingsOf = [];
							foreach ($classes as $runtimeClass) {
								$readingsOf[] = [
									$this->judge->judge(
										$context,
										$runtimeClass,
										$destination,
										$arguments,
										$mapping,
										$test,
										$scope,
										true,
										$unparsed,
									),
									$assumption,
									$runtimeClass->getName(),
								];
							}
						}
					}

					foreach ($readingsOf as [$reading, $assumption, $readingClass]) {
						$readings++;
						if (
							!$reading instanceof UnjudgedReading
							|| $reading->getKind() !== UnjudgedReading::PRESENTER_NAME
						) {
							$named[$destination . "\0" . $readingClass] = true;
						}

						if ($reading instanceof UnjudgedReading) {
							$unjudged[] = [$destination, $reading];

							continue;
						}

						$kinds = [];
						foreach ($reading ?? [] as $finding) {
							$findings[$finding->key()] ??= $finding;
							$kinds[$finding->getKind()] = true;
							if ($assumption !== null) {
								$assumptions[$finding->key()][$assumption] = true;
							}
						}

						foreach ($kinds as $kind => $true) {
							$kindCounts[$kind] = ($kindCounts[$kind] ?? 0) + 1;
						}
					}
				}
			}
		}

		$errors = [];
		foreach ($findings as $key => $finding) {
			$errors[] = self::error(
				$node,
				$finding,
				($kindCounts[$finding->getKind()] ?? 0) >= $readings,
				array_keys(($assumptions[$key] ?? []) + array_fill_keys($destinationAssumptions, true)),
				$possible,
			);
		}

		foreach ($unjudged as [$destination, $reading]) {
			if (
				$reading->getKind() === UnjudgedReading::PRESENTER_NAME
				&& isset($named[$destination . "\0" . $reading->getClass()])
			) {
				continue;
			}

			$builder = RuleErrorBuilder::message($reading->getMessage())
				->identifier(self::PREFIX . $reading->getKind())
				->line($node->getStartLine());
			foreach ($reading->getTips() as $tip) {
				$builder->addTip($tip);
			}

			$errors[] = $builder->build();

			break;
		}

		return $errors;
	}

	/**
	 * @param list<string> $assumptions the tips of the closed project the readings giving the finding rest on
	 */
	private static function error(
		Node $node,
		LinkFinding $finding,
		bool $certain,
		array $assumptions,
		?string $possible
	): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($finding->getMessage())
			->identifier(self::PREFIX . self::identifier($finding->getKind(), $certain && $possible === null))
			->line($node->getStartLine());
		$tip = $finding->getTip();
		if (!$certain) {
			$builder->addTip('Not every destination, linking class or container the link may have reads it so.');
		}

		if ($possible !== null) {
			$builder->addTip($possible);
		}

		if ($tip !== null) {
			$builder->addTip($tip);
		}

		foreach ($assumptions as $assumption) {
			$builder->addTip($assumption);
		}

		return $builder->build();
	}

	private static function identifier(string $kind, bool $certain): string
	{
		return $certain || strpos($kind, 'possibly') === 0 ? $kind : 'possibly' . ucfirst($kind);
	}

}
