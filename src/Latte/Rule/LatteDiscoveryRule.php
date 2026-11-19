<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Cache\LatteRenderFactsValueExtension;
use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_map;
use function array_values;
use function count;
use function implode;
use function sprintf;
use function strpos;

/**
 * @implements Rule<InClassNode>
 */
final class LatteDiscoveryRule implements Rule
{

	public const OPAQUE_IDENTIFIER = 'orisai.nette.latte.fileDiscoveryOpaque';

	public const MUTATION_IDENTIFIER = 'orisai.nette.latte.ineffectiveTemplateMutation';

	public const VIEW_MISSING_IDENTIFIER = 'orisai.nette.latte.viewMissing';

	public const ACTION_MISSING_IDENTIFIER = 'orisai.nette.latte.actionMissing';

	public const UNSENT_SETUP_IDENTIFIER = 'orisai.nette.latte.unsentTemplateSetup';

	public const POSSIBLY_UNSENT_SETUP_IDENTIFIER = 'orisai.nette.latte.possiblyUnsentTemplateSetup';

	private RenderFactsAssembler $renderWalk;

	private PhpFactsCache $renderFactsCache;

	private bool $enabled;

	private bool $discoveryEnabled;

	private bool $mappingSourceConfigured;

	public function __construct(
		ConfigurationGuard $guard,
		RenderFactsAssembler $renderWalk,
		PhpFactsCache $renderFactsCache
	)
	{
		$guard->validate();
		$this->renderWalk = $renderWalk;
		$this->renderFactsCache = $renderFactsCache;
		$this->enabled = $guard->isLatteEnabled();
		$this->discoveryEnabled = $guard->isLatteDiscoveryEnabled();
		$this->mappingSourceConfigured = $guard->hasTemplateFactoryContainerLoader();
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	/**
	 * @param InClassNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		// Before any other work: a flag-off consumer must pay no walk or cache cost at all.
		if (!$this->enabled) {
			return [];
		}

		// Compiled LatteTpl_* classes report the .latte file itself as their source - raw Latte
		// source is unparseable for the walk, and discovery describes hand-written render-side
		// classes, never compiled template output.
		if (TemplatePath::is($scope->getFile())) {
			return [];
		}

		$classReflection = $node->getClassReflection();
		if (!$classReflection->isClass() || $classReflection->isAnonymous()) {
			return [];
		}

		$walk = $this->renderWalk;
		$className = $classReflection->getName();
		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, $className);
		$facts = $this->renderFactsCache->remember(
			$className,
			static fn (): PhpRenderFacts => $walk->factsFor($className),
		);

		// Shared qualification gate: a non-qualifying class carries no discovery fact at all.
		if (!Qualification::qualifies($facts)) {
			return [];
		}

		$errors = [];
		$discovery = $facts->getDiscovery();
		$ownSetFileLines = self::ownSetFileLines($facts, $scope->getFile());
		// With discovery switched off there is nothing to be opaque about.
		if (
			$this->discoveryEnabled
			&& $discovery !== null
			&& !self::nothingToDiscover($classReflection, $facts, $scope->getFile(), $ownSetFileLines)
		) {
			foreach ($discovery->getMissing() as $missing) {
				$errors[] = RuleErrorBuilder::message(sprintf("Template file '%s' does not exist.", $missing['path']))
					->identifier(TemplateTypeChecker::MISSING_IDENTIFIER)
					->tip($missing['reason'])
					->line($missing['file'] === $scope->getFile() ? $missing['line'] : $node->getStartLine())
					->build();
			}

			foreach ($discovery->getOpaques() as $opaque) {
				// With no mapping source configured every presenter reads as unmapped, which tells the user
				// nothing; the fact keeps the opaque, so templateMissing still backs off from it.
				if (
					!$this->mappingSourceConfigured
					&& strpos($opaque['reason'], DiscoveryResolver::UNRESOLVED_PRESENTER_REASON) === 0
				) {
					continue;
				}

				// Only an abstract class has an abstract convention method, and it never runs: every
				// concrete descendant implements the method and reports its own hole.
				if (strpos($opaque['reason'], DiscoveryResolver::ABSTRACT_CONVENTION_REASON) === 0) {
					continue;
				}

				$line = $opaque['line'];
				$errors[] = RuleErrorBuilder::message('Template file discovery is opaque.')
					->identifier(self::OPAQUE_IDENTIFIER)
					->tip($opaque['reason'] . '.')
					// Every non-null opaque line is a setFile site line, and the walk follows calls
					// into ancestors - a site the analysed file does not own belongs to an ancestor's
					// file, where its line number means nothing. Those (and holes with no site at all:
					// unresolved presenter name, unassigned locator override) anchor at the class
					// declaration instead.
					->line($line !== null && isset($ownSetFileLines[$line]) ? $line : $node->getStartLine())
					->build();
			}

			if ($discovery->getOpaques() === [] && !$facts->hasOpenViewSet() && !$classReflection->isAbstract()) {
				foreach (self::missingWrites($classReflection, $facts, $discovery) as $missing) {
					$errors[] = RuleErrorBuilder::message($missing['message'])
						->identifier($missing['identifier'])
						->tip($missing['tip'])
						->line(
							$missing['site']['file'] === $scope->getFile() ? $missing['site']['line'] : $node->getStartLine(),
						)
						->build();
				}
			}
		}

		// MutationFact carries no site file (unlike SetFileFact above), so a setView/changeAction
		// inherited from an ancestor is reported at the ancestor's line number in this file - no
		// corpus occurrence, and closing it needs the site file on the fact itself.
		foreach ($facts->getMutations() as $mutation) {
			// EFFECTIVE_MAYBE is the conservative state (spec section 3) - only a provably
			// out-of-window call is reported.
			if ($mutation->getEffectiveness() !== MutationFact::EFFECTIVE_NO) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'Call to %s() has no effect at this point of the presenter lifecycle.',
				$mutation->getKind(),
			))
				->identifier(self::MUTATION_IDENTIFIER)
				->tip($mutation->getPhase() === MutationFact::PHASE_CONSTRUCT
					? 'The request sets the action and the view after the constructor and the inject methods run.'
					: 'The template file of the view is chosen before shutdown() runs.')
				->line($mutation->getLine())
				->build();
		}

		foreach ($facts->getUnsentSetups() as $setup) {
			if ($setup['file'] !== $scope->getFile()) {
				continue;
			}

			$certain = $setup['certainty'] === Certainty::HAPPENS;
			if ($setup['kind'] === 'assign') {
				$message = sprintf(
					$certain
						? 'Template variable $%s is assigned on paths that send no template.'
						: 'Template variable $%s might be assigned on paths that send no template.',
					(string) $setup['name'],
				);
			} else {
				$message = $certain
					? 'Call to setFile() sets a file on paths that send no template.'
					: 'Call to setFile() might set a file on paths that send no template.';
			}

			$errors[] = RuleErrorBuilder::message($message)
				->identifier($certain ? self::UNSENT_SETUP_IDENTIFIER : self::POSSIBLY_UNSENT_SETUP_IDENTIFIER)
				->tip(sprintf(
					$certain
						? 'Every path of %s running it redirects or sends another response.'
						: 'Every path of %s running it redirects or sends a response, which may not be this template.',
					self::actionsOf($setup['actions']),
				))
				->line($setup['line'])
				->build();
		}

		return $errors;
	}

	/**
	 * @param list<string> $actions
	 */
	private static function actionsOf(array $actions): string
	{
		$named = [];
		$unknown = false;
		foreach ($actions as $action) {
			if ($action === Lifecycle::UNKNOWN_ACTION) {
				$unknown = true;
			} else {
				$named[] = "'" . $action . "'";
			}
		}

		$described = $named === [] ? [] : [(count($named) === 1 ? 'action ' : 'actions ') . implode(', ', $named)];
		if ($unknown) {
			$described[] = 'an action nothing names';
		}

		return implode(' and ', $described);
	}

	// An abstract class is never the class that runs: Nette's own PresenterFactory rejects an
	// abstract presenter outright and no control can be instantiated either. A hole in ITS discovery
	// is worth reporting only when the class contributes a renderable site of its own - an own
	// setFile (an abstract control base whose createTemplate() writes a dynamic path is exactly
	// that) or an own view site (an action/render hook, a setView call). With neither, there is
	// nothing to discover here at all: every concrete descendant carries its own facts, resolves its
	// own candidates under its own name and reports its own holes.

	/**
	 * @param array<int, true> $ownSetFileLines
	 */
	private static function nothingToDiscover(
		ClassReflection $classReflection,
		PhpRenderFacts $facts,
		string $file,
		array $ownSetFileLines
	): bool
	{
		if (!$classReflection->isAbstract() || $ownSetFileLines !== []) {
			return false;
		}

		foreach ($facts->getViews() as $view) {
			foreach ($view->getSites() as $site) {
				if ($site['file'] === $file) {
					return false;
				}
			}
		}

		return true;
	}

	// A literal setView() naming a view no template file exists for, and a literal changeAction() naming an action
	// with no action<Name>() or render<Name>() method and no template file: both fail the request at the render
	// (LifecycleStepsParityTest). An action with a method needs no template, as it may send another response.

	/**
	 * @return list<array{identifier: string, message: string, tip: string, site: array{file: string, line: int}}>
	 */
	private static function missingWrites(
		ClassReflection $class,
		PhpRenderFacts $facts,
		DiscoveryFact $discovery
	): array
	{
		$candidatesOf = $discovery->getViewCandidates();
		$missing = [];
		foreach ($facts->getViews() as $name => $view) {
			$candidates = $candidatesOf[$name] ?? [];
			if ($candidates === []) {
				continue;
			}

			foreach ($candidates as $candidate) {
				if ($candidate->exists()) {
					continue 2;
				}
			}

			$tried = implode(
				', ',
				array_map(static fn (CandidatePath $candidate): string => $candidate->getPath(), $candidates),
			);
			$sites = $view->getSites();
			foreach ($view->getSources() as $index => $source) {
				if (
					!$source instanceof MutationFact
					|| $source->getArgument() !== $name
					|| $source->getEffectiveness() === MutationFact::EFFECTIVE_NO
					|| !isset($sites[$index])
				) {
					continue;
				}

				$site = $sites[$index];
				if ($source->getKind() === MutationFact::KIND_SET_VIEW) {
					$missing[$site['file'] . ':' . $site['line']] = [
						'identifier' => self::VIEW_MISSING_IDENTIFIER,
						'message' => sprintf("Call to setView() names view '%s', which has no template file.", $name),
						'tip' => sprintf('Tried: %s.', $tried),
						'site' => $site,
					];
				} elseif (
					$source->getKind() === MutationFact::KIND_SET_ACTION
					&& !$class->hasMethod('action' . $name)
					&& !$class->hasMethod('render' . $name)
				) {
					$missing[$site['file'] . ':' . $site['line']] = [
						'identifier' => self::ACTION_MISSING_IDENTIFIER,
						'message' => sprintf(
							"Call to changeAction() names action '%s', which has no action or render method and no template file.",
							$name,
						),
						'tip' => sprintf('Tried: %s.', $tried),
						'site' => $site,
					];
				}
			}
		}

		return array_values($missing);
	}

	/**
	 * @return array<int, true>
	 */
	private static function ownSetFileLines(PhpRenderFacts $facts, string $file): array
	{
		$lines = [];
		foreach ($facts->getSetFileTargets() as $target) {
			$site = $target->getSite();
			if ($site['file'] === $file) {
				$lines[$site['line']] = true;
			}
		}

		return $lines;
	}

}
