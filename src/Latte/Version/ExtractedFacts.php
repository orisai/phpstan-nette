<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version;

use Closure;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Includes\TemplateFacts;

/** Template facts, each resolved on first access and memoised. */
final class ExtractedFacts
{

	/** @var Closure(): Declarations */
	private Closure $declarationsResolver;

	/** @var Closure(): TemplateFacts */
	private Closure $templateFactsResolver;

	/** @var Closure(): array{list<FormSite>, list<FormRegion>} */
	private Closure $formFactsResolver;

	private ?Declarations $declarations = null;

	private ?TemplateFacts $templateFacts = null;

	/** @var array{list<FormSite>, list<FormRegion>}|null */
	private ?array $formFacts = null;

	/**
	 * @param Closure(): Declarations $declarationsResolver
	 * @param Closure(): TemplateFacts $templateFactsResolver
	 * @param Closure(): array{list<FormSite>, list<FormRegion>} $formFactsResolver
	 */
	private function __construct(
		Closure $declarationsResolver,
		Closure $templateFactsResolver,
		Closure $formFactsResolver
	)
	{
		$this->declarationsResolver = $declarationsResolver;
		$this->templateFactsResolver = $templateFactsResolver;
		$this->formFactsResolver = $formFactsResolver;
	}

	/**
	 * @param Closure(): Declarations $declarations
	 * @param Closure(): TemplateFacts $templateFacts
	 * @param Closure(): array{list<FormSite>, list<FormRegion>} $formFacts
	 */
	public static function lazy(Closure $declarations, Closure $templateFacts, Closure $formFacts): self
	{
		return new self($declarations, $templateFacts, $formFacts);
	}

	/**
	 * @param list<FormSite> $formSites
	 * @param list<FormRegion> $formRegions
	 */
	public static function eager(
		Declarations $declarations,
		TemplateFacts $templateFacts,
		array $formSites,
		array $formRegions = []
	): self
	{
		return new self(
			static fn (): Declarations => $declarations,
			static fn (): TemplateFacts => $templateFacts,
			static fn (): array => [$formSites, $formRegions],
		);
	}

	public function getDeclarations(): Declarations
	{
		return $this->declarations ??= ($this->declarationsResolver)();
	}

	public function getTemplateFacts(): TemplateFacts
	{
		return $this->templateFacts ??= ($this->templateFactsResolver)();
	}

	/**
	 * @return list<FormSite>
	 */
	public function getFormSites(): array
	{
		return $this->formFacts()[0];
	}

	/**
	 * @return list<FormRegion>
	 */
	public function getFormRegions(): array
	{
		return $this->formFacts()[1];
	}

	/**
	 * @return array{list<FormSite>, list<FormRegion>}
	 */
	private function formFacts(): array
	{
		return $this->formFacts ??= ($this->formFactsResolver)();
	}

}
