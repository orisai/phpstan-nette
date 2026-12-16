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
	 * @return list<IdentifierRuleError>
	 */
	public function judge(
		Node $node,
		array $readers,
		array $destinations,
		LinkArguments $arguments,
		bool $test,
		Scope $scope
	): array
	{
		$mappings = $this->mappings->get() ?? [null];
		$readings = 0;
		$kindCounts = [];
		$findings = [];
		foreach ($destinations as $destination) {
			foreach ($readers as [$context, $class]) {
				foreach ($mappings as $mapping) {
					$readings++;
					$judged = $this->judge->judge($context, $class, $destination, $arguments, $mapping, $test, $scope);
					$kinds = [];
					foreach ($judged ?? [] as $finding) {
						$findings[$finding->key()] ??= $finding;
						$kinds[$finding->getKind()] = true;
					}

					foreach ($kinds as $kind => $true) {
						$kindCounts[$kind] = ($kindCounts[$kind] ?? 0) + 1;
					}
				}
			}
		}

		$errors = [];
		foreach ($findings as $finding) {
			$errors[] = self::error($node, $finding, ($kindCounts[$finding->getKind()] ?? 0) >= $readings);
		}

		return $errors;
	}

	private static function error(Node $node, LinkFinding $finding, bool $certain): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($finding->getMessage())
			->identifier(self::PREFIX . self::identifier($finding->getKind(), $certain))
			->line($node->getStartLine());
		$tip = $finding->getTip();
		if (!$certain) {
			$builder->tip('Not every destination, linking class or container the link may have reads it so.');
		}

		if ($tip !== null) {
			$builder->tip($tip);
		}

		return $builder->build();
	}

	private static function identifier(string $kind, bool $certain): string
	{
		return $certain || strpos($kind, 'possibly') === 0 ? $kind : 'possibly' . ucfirst($kind);
	}

}
