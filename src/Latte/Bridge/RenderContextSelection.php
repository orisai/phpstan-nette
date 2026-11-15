<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;

// The renders of a renderer that may render a template its discovery record links to it: those of the record's
// view, rendering its file, or rendering a file or view the trace cannot name. None, when the renderer has renders
// and no path of it renders the template - it exists by convention, but only an outside caller may render it.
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
		$reaching = [];
		foreach ($facts->getRenderContexts() as $context) {
			$contextView = $context->getView();
			if ($view !== null && $contextView !== null && $contextView !== $view) {
				continue;
			}

			$file = $context->getFile();
			if (
				$kind === CandidatePath::KIND_LAYOUT
				|| $file === $template
				|| ($file === null && (!$context->isConventional() || $kind === CandidatePath::KIND_FORMULA))
			) {
				$reaching[] = $context;
			}
		}

		return $reaching;
	}

	public static function isUnrendered(PhpRenderFacts $facts, string $kind, ?string $view, string $template): bool
	{
		return $facts->getRenderContexts() !== []
			&& $facts->getRenderTargetOpeners() === []
			&& self::reaching($facts, $kind, $view, $template) === [];
	}

	// Why a render lacks a name, without repeating the render: a branch in the very method the render is named by is
	// just conditional.
	public static function reasonFor(string $label, string $reason): string
	{
		return $reason === 'conditionally in ' . $label ? 'conditionally' : $reason;
	}

	public static function unrenderedReason(string $className): string
	{
		return 'elsewhere, as no lifecycle path of ' . $className . ' renders this template';
	}

}
