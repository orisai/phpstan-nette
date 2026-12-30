<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Adds\CollectedAddFacts;
use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\ExistencePendingJudgement;
use OriPhpstan\Nette\Component\PendingExistenceCollector;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\RerunValueExtension;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_diff;
use function array_diff_key;
use function array_fill_keys;
use function array_values;
use function count;
use function implode;
use function in_array;
use function ksort;
use function sprintf;

/**
 * A `@orisai-nette-component-scope` line of a closed project, or an actor or an action of it, that no analysed code uses.
 *
 * @implements Rule<CollectedDataNode>
 */
final class UnusedScopeTagRule implements Rule
{

	private bool $enabled;

	private ScopeUses $uses;

	private ComponentTagChecks $checks;

	private TagFiles $files;

	private ReflectionProvider $reflectionProvider;

	private ComponentAddIndex $index;

	private ComponentAdds $adds;

	private ConfiguredCalls $configured;

	private ExistencePendingJudgement $pending;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		PackageType $packageType,
		ScopeUses $uses,
		ComponentTagChecks $checks,
		TagFiles $files,
		ReflectionProvider $reflectionProvider,
		ComponentAddIndex $index,
		ComponentAdds $adds,
		ConfiguredCalls $configured,
		ExistencePendingJudgement $pending
	)
	{
		$guard->validate();
		$this->enabled = $enabled && $packageType->get() === PackageType::PROJECT;
		$this->uses = $uses;
		$this->checks = $checks;
		$this->files = $files;
		$this->reflectionProvider = $reflectionProvider;
		$this->index = $index;
		$this->adds = $adds;
		$this->configured = $configured;
		$this->pending = $pending;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		// The rules on templates judge form tags at the end of the run and leave their uses here.
		$scope->trackValueDependency(RerunValueExtension::class, self::class);
		$used = [];
		$collected = array_values(SentText::decode($node->get(ScopeUseCollector::class)));
		foreach ([$this->uses->take(), ...$collected] as $uses) {
			foreach ($uses as [$class, $operands, $parts]) {
				$used[$class . ' ' . $operands] = ($used[$class . ' ' . $operands] ?? []) + array_fill_keys(
					$parts,
					true,
				);
			}
		}

		$errors = [];
		foreach ($this->declared($node) as $file => $classes) {
			foreach ($classes as [$class, $line, $lines]) {
				foreach ($lines as $operands) {
					$error = self::ofLine($class, $operands, $used[$class . ' ' . $operands] ?? []);
					if ($error !== null) {
						$errors[$file . ' ' . $line . ' ' . $operands] = $error->file($file)->line($line)->build();
					}
				}
			}
		}

		return $errors === [] || !$this->isWhole($node)
			? []
			: array_values(array_diff_key($errors, $this->ofUnknownPath($node, $errors)));
	}

	/**
	 * The lines of the analysed files and of the stub files.
	 *
	 * @return array<string, list<array{string, int, list<string>}>> by file
	 */
	private function declared(CollectedDataNode $node): array
	{
		$declared = SentText::decode($node->get(ScopeLineCollector::class));
		foreach ($this->files->getTaggedStubs(false) as $file => $nodes) {
			foreach ((new NodeFinder())->findInstanceOf($nodes, ClassLike::class) as $classLike) {
				$name = DeclaredNames::ofClass($classLike);
				$docComment = $classLike->getDocComment();
				if ($name === null || $docComment === null || !$this->reflectionProvider->hasClass($name)) {
					continue;
				}

				$class = $this->reflectionProvider->getClass($name);
				$lines = [];
				foreach ($this->checks->linesInEffect($docComment->getText(), $class) as [$operands]) {
					$lines[] = $operands;
				}

				$declared[$file][] = [$class->getName(), $classLike->getStartLine(), $lines];
			}
		}

		ksort($declared);

		return $declared;
	}

	/**
	 * @param array<string, true> $used the actors and actions of the line that are used
	 * @return RuleErrorBuilder<IdentifierRuleError>|null
	 */
	private static function ofLine(string $class, string $operands, array $used): ?RuleErrorBuilder
	{
		$line = ScopeTag::line($operands, null);
		$parts = [...$line->getActors(), ...$line->getActions()];
		$unused = [];
		foreach ($parts as $part) {
			if (!isset($used[$part])) {
				$unused[] = $part;
			}
		}

		if ($unused === []) {
			return null;
		}

		$whole = count($unused) === count($parts);
		$tag = ScopeTag::Name . ' ' . $operands;

		return RuleErrorBuilder::message(sprintf(
			$whole
				? '%s is unused, no code does what it allows with %s.'
				: "%s: '%s' is unused, no code does what it allows with %s.",
			$tag,
			...($whole ? [$class] : [implode("', '", $unused), $class]),
		))
			->identifier(AccessWording::PREFIX . 'unusedTag')
			->tip(
				$whole ? 'Remove the line.' : sprintf(
					'Write %s %s.',
					ScopeTag::Name,
					self::without($line, $operands, $unused),
				),
			);
	}

	/**
	 * @param list<string> $unused
	 */
	private static function without(ScopeLine $line, string $operands, array $unused): string
	{
		$words = ScopeTag::words($operands);
		$words[0] = implode('|', array_diff($line->getActors(), $unused));
		$words[1] = implode('|', array_diff($line->getActions(), $unused));
		if (in_array(Action::ADD, $unused, true)) {
			// The class goes with add only.
			unset($words[3]);
		}

		return implode(' ', $words);
	}

	/**
	 * The errors of lines reported for their path, which nothing can use.
	 *
	 * @param array<string, IdentifierRuleError> $errors by file, line and operands
	 * @return array<string, true>
	 */
	private function ofUnknownPath(CollectedDataNode $node, array $errors): array
	{
		$unknown = [];
		$adds = null;
		foreach ($node->iterate(PendingExistenceCollector::class) as $file => $entries) {
			foreach (SentText::decode($entries) as $entry) {
				$key = $file . ' ' . $entry[3] . ' ' . $entry[5];
				if ($entry[0] !== ExistencePendingJudgement::TAG || !isset($errors[$key])) {
					continue;
				}

				$adds ??= $this->adds->withFacts(new CollectedAddFacts($this->index, $node, true, $this->configured));
				if ($this->pending->isUnknownPath($entry[4], $adds)) {
					$unknown[$key] = true;
				}
			}
		}

		return $unknown;
	}

	/**
	 * Whether the run analysed every file of the project, so that no other one may use a line.
	 */
	private function isWhole(CollectedDataNode $node): bool
	{
		$analysed = [];
		foreach ($node->iterate(TypedAddsCollector::class) as $file => $_) {
			$analysed[$this->index->nameOf($file)] = true;
		}

		return $this->index->covers($analysed);
	}

}
