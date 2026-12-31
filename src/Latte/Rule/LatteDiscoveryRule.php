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
use OriPhpstan\Trace\Support\SentText;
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
use function preg_match;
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
		if (!$this->enabled) {
			return [];
		}

		if (TemplatePath::is($scope->getFile())) {
			return [];
		}

		$classReflection = $node->getClassReflection();
		if (!$classReflection->isClass() || $classReflection->isAnonymous()) {
			return [];
		}

		$walk = $this->renderWalk;
		$className = $classReflection->getName();
		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, SentText::encode($className));
		$facts = $this->renderFactsCache->remember(
			$className,
			static fn (): PhpRenderFacts => $walk->factsFor($className),
		);

		if (!Qualification::qualifies($facts)) {
			return [];
		}

		$errors = [];
		$discovery = $facts->getDiscovery();
		$ownSetFileLines = self::ownSetFileLines($facts, $scope->getFile());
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
				// Without a mapping source every presenter is unmapped; the fact keeps the opaque for templateMissing.
				if (
					!$this->mappingSourceConfigured
					&& strpos($opaque['reason'], DiscoveryResolver::UNRESOLVED_PRESENTER_REASON) === 0
				) {
					continue;
				}

				// Every concrete descendant implements the abstract convention method and reports its own hole.
				if (strpos($opaque['reason'], DiscoveryResolver::ABSTRACT_CONVENTION_REASON) === 0) {
					continue;
				}

				$line = $opaque['line'];
				$errors[] = RuleErrorBuilder::message('Template file discovery is opaque.')
					->identifier(self::OPAQUE_IDENTIFIER)
					->tip($opaque['reason'] . '.')
					// A setFile site in an ancestor's file, or no site at all, anchors at the class declaration.
					->line($line !== null && isset($ownSetFileLines[$line]) ? $line : $node->getStartLine())
					->build();
			}

			if ($discovery->getOpaques() === [] && !$facts->hasOpenViewSet() && !$classReflection->isAbstract()) {
				$written = [];
				foreach (self::missingWrites($classReflection, $facts, $discovery) as $missing) {
					$written[$missing['view']] = true;
					$errors[] = RuleErrorBuilder::message($missing['message'])
						->identifier($missing['identifier'])
						->tip($missing['tip'])
						->line(
							$missing['site']['file'] === $scope->getFile() ? $missing['site']['line'] : $node->getStartLine(),
						)
						->build();
				}

				foreach (self::missingViews($classReflection, $facts, $discovery, $written) as $tried => $views) {
					$view = count($views) === 1 && $views[0] !== '' ? $views[0] : null;
					$errors[] = RuleErrorBuilder::message(sprintf(
						'No template file found for %s (tried: %s).',
						$view === null ? $className : $className . '::' . $view,
						$tried,
					))
						->identifier(TemplateTypeChecker::MISSING_IDENTIFIER)
						->line(
							$view === null
								? $node->getStartLine()
								: self::viewLine($classReflection, $view, $scope->getFile()) ?? $node->getStartLine(),
						)
						->build();
				}
			}
		}

		if ($this->discoveryEnabled && $discovery !== null) {
			$reported = [];
			foreach ($discovery->getOpenRenders() as $render) {
				if ($render['reason'] === null) {
					continue;
				}

				$line = $render['line'] !== null && $render['file'] === $scope->getFile()
					? $render['line']
					: $node->getStartLine();
				if (isset($reported[$line])) {
					continue;
				}

				$reported[$line] = true;
				$errors[] = RuleErrorBuilder::message('Template file discovery is opaque.')
					->identifier(self::OPAQUE_IDENTIFIER)
					->tip($render['reason'] . '.')
					->line($line)
					->build();
			}
		}

		foreach ($facts->getMutations() as $mutation) {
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

	/**
	 * Whether the class is abstract with no setFile or view site of its own; its concrete descendants report their
	 * own holes.
	 *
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

	/**
	 * Literal setView() calls naming a view with no template file, and changeAction() calls naming an action with no
	 * action<Name>() or render<Name>() method and no template file: both fail the request at the render.
	 *
	 * @return list<array{identifier: string, message: string, tip: string, site: array{file: string, line: int}, view: string}>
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
						'view' => $name,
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
						'view' => $name,
					];
				}
			}
		}

		return array_values($missing);
	}

	/**
	 * Views a traced path renders with every candidate of their template file missing.
	 *
	 * @param array<string, true> $written views a setView() or changeAction() finding covers
	 * @return array<string, list<string>> tried paths => views
	 */
	private static function missingViews(
		ClassReflection $class,
		PhpRenderFacts $facts,
		DiscoveryFact $discovery,
		array $written
	): array
	{
		$unsent = [];
		foreach ($facts->getUnsentSetups() as $setup) {
			if ($setup['kind'] === 'setFile' && $setup['certainty'] === Certainty::HAPPENS) {
				foreach ($setup['actions'] as $action) {
					$unsent[$action] = true;
				}
			}
		}

		$missing = [];
		foreach ($discovery->getViewCandidates() as $view => $candidates) {
			$view = (string) $view;
			if ($candidates === [] || isset($written[$view])) {
				continue;
			}

			$fileSet = false;
			foreach ($candidates as $candidate) {
				if ($candidate->exists()) {
					continue 2;
				}

				$fileSet = $fileSet
					|| ($candidate->getKind() !== CandidatePath::KIND_FORMULA && !isset($unsent[$view]));
			}

			$resolves = false;
			foreach ($facts->getRenderContexts() as $context) {
				if (self::entersByAnInheritedNonPublicMethod($class, $context->getLabel())) {
					continue;
				}

				$resolves = $resolves || $fileSet || ($context->getView() === $view && $context->isConventional());
			}

			if ($resolves) {
				$missing[implode(
					', ',
					array_map(static fn (CandidatePath $candidate): string => $candidate->getPath(), $candidates),
				)][] = $view;
			}
		}

		return $missing;
	}

	/**
	 * Whether the render is entered by a protected or private method of an ancestor: nothing outside may call it and
	 * the class does not.
	 */
	private static function entersByAnInheritedNonPublicMethod(ClassReflection $class, string $label): bool
	{
		if (preg_match('~^(?<class>[\\w\\\\]+)::(?<method>\\w+)\\(\\)$~', $label, $match) !== 1) {
			return false;
		}

		$native = $class->getNativeReflection();
		if ($match['class'] === $class->getName() || !$native->hasMethod($match['method'])) {
			return false;
		}

		return !$native->getMethod($match['method'])->isPublic();
	}

	/**
	 * Line of the view's render or action method declared in the file, null when it has none there.
	 */
	private static function viewLine(ClassReflection $class, string $view, string $file): ?int
	{
		$native = $class->getNativeReflection();
		foreach (['render', 'action'] as $prefix) {
			if (!$native->hasMethod($prefix . $view)) {
				continue;
			}

			$method = $native->getMethod($prefix . $view);
			$line = $method->getStartLine();
			if ($method->getFileName() === $file && $line !== false) {
				return $line;
			}
		}

		return null;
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
