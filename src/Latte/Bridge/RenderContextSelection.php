<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use function fnmatch;
use const FNM_PATHNAME;

/**
 * The renders of a renderer that may render a template its discovery record links to it: those of the record's view,
 * rendering its file, or rendering a file or view the trace cannot name.
 */
final class RenderContextSelection
{

	private function __construct()
	{
	}

	/**
	 * @return list<RenderContextFact>
	 */
	public static function reaching(PhpRenderFacts $facts, string $kind, ?string $view, string $template): array
	{
		return self::among($facts->getRenderContexts(), $kind, $view, $template);
	}

	/**
	 * @param list<RenderContextFact> $contexts
	 * @return list<RenderContextFact>
	 */
	private static function among(array $contexts, string $kind, ?string $view, string $template): array
	{
		$reaching = [];
		foreach ($contexts as $context) {
			$contextView = $context->getView();
			if ($view !== null && $contextView !== null && $contextView !== $view) {
				continue;
			}

			$file = $context->getFile();
			if (
				$kind === CandidatePath::KIND_LAYOUT
				|| $file === $template
				|| ($file === null && $context->isConventional() && $kind === CandidatePath::KIND_FORMULA)
				|| ($file === null && !$context->isConventional() && self::alternativesMatch($context, $template))
			) {
				$reaching[] = $context;
			}
		}

		return $reaching;
	}

	/**
	 * Whether the render's file alternatives may be the template: no alternatives, or an unknown one, may be any file.
	 */
	private static function alternativesMatch(RenderContextFact $context, string $template): bool
	{
		$alternatives = $context->getAlternatives();
		if ($alternatives === []) {
			return true;
		}

		foreach ($alternatives as $alternative) {
			if (
				$alternative['kind'] === 'unknown'
				|| ($alternative['kind'] === 'literal' && $alternative['path'] === $template)
				|| ($alternative['kind'] === 'pattern' && fnmatch($alternative['path'], $template, FNM_PATHNAME))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the render may be of any file: one the trace cannot name, alone or as an alternative.
	 */
	public static function rendersAnyFile(RenderContextFact $context): bool
	{
		if ($context->getFile() !== null || $context->isConventional()) {
			return false;
		}

		foreach ($context->getAlternatives() as $alternative) {
			if ($alternative['kind'] === 'unknown') {
				return true;
			}
		}

		return $context->getAlternatives() === [];
	}

	public static function reachesOnlyByPattern(RenderContextFact $context, string $template): bool
	{
		if ($context->getFile() !== null || $context->isConventional() || $context->getAlternatives() === []) {
			return false;
		}

		foreach ($context->getAlternatives() as $alternative) {
			if ($alternative['kind'] === 'literal' && $alternative['path'] === $template) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the renderer has renders and no path of it renders the template: only an outside caller may render it.
	 */
	public static function isUnrendered(PhpRenderFacts $facts, string $kind, ?string $view, string $template): bool
	{
		return ($facts->getRenderContexts() !== [] || $facts->isLifecycleTraced())
			&& $facts->getRenderTargetOpeners() === []
			&& self::reaching($facts, $kind, $view, $template) === []
			&& self::endsReaching($facts, $kind, $view, $template) === [];
	}

	/**
	 * Whether a presenter no path of which sends a template, and which hands none on, renders no view and so no layout.
	 */
	public static function rendersNoView(PhpRenderFacts $facts, string $kind, ?string $view, string $template): bool
	{
		return $facts->isLifecycleTraced()
			&& $facts->getRenderContexts() === []
			&& self::isUnrendered($facts, $kind, $view, $template);
	}

	/**
	 * @return list<RenderContextFact> the template objects the renderer hands on at the end of its paths whose file may
	 *   be the template
	 */
	public static function endsReaching(PhpRenderFacts $facts, string $kind, ?string $view, string $template): array
	{
		return self::among($facts->getEndContexts(), $kind, $view, $template);
	}

	/**
	 * Why a render lacks a name, without repeating the render: a branch in the very method the render is named by is
	 * just conditional.
	 */
	public static function reasonFor(string $label, string $reason): string
	{
		return $reason === 'conditionally in ' . $label ? 'conditionally' : $reason;
	}

	public static function unrenderedReason(string $className): string
	{
		return 'elsewhere, as no lifecycle path of ' . $className . ' renders this template';
	}

}
