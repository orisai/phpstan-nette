<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Runtime\Defaults;
use Latte\Runtime\Filters;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Includes\TagArgument;
use OriPhpstan\Nette\Latte\Includes\TemplateFacts;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\CompiledTemplate;
use OriPhpstan\Nette\Latte\Version\DefaultCallables;
use OriPhpstan\Nette\Latte\Version\ExtractedFacts;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapter;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use function array_keys;
use function strtolower;

final class Latte2Adapter implements LatteVersionAdapter
{

	private LatteCompiler $compiler;

	private DeclarationScanner $scanner;

	private TemplateFactExtractor $factExtractor;

	private FormSiteScanner $formSiteScanner;

	private ShapeFamily $family;

	public function __construct(
		LatteCompiler $compiler,
		DeclarationScanner $scanner,
		TemplateFactExtractor $factExtractor,
		FormSiteScanner $formSiteScanner
	)
	{
		$this->compiler = $compiler;
		$this->scanner = $scanner;
		$this->factExtractor = $factExtractor;
		$this->formSiteScanner = $formSiteScanner;
		$this->family = new ShapeFamily(ShapeFamily::LATTE_2, ShapeFamily::FORMS_MACROS);
	}

	public function compile(string $source, string $className, string $relativePath): CompiledTemplate
	{
		return new CompiledTemplate(
			$this->compiler->compile($source, $className, $this->family->id() . '|' . self::class),
			$this->extractFacts($source, $relativePath),
		);
	}

	public function extractFacts(string $source, string $relativePath): ExtractedFacts
	{
		return ExtractedFacts::lazy(
			fn (): Declarations => $this->scanner->scan($source),
			fn (): TemplateFacts => $this->factExtractor->extract($source, $relativePath),
			/** @return array{list<FormSite>, list<FormRegion>} */
			fn (): array => $this->formSiteScanner->scan($source),
		);
	}

	public function factsSalt(): string
	{
		return $this->compiler->harvestSalt();
	}

	public function lineMarkerPattern(): string
	{
		return $this->family->lineMarkerPattern();
	}

	public function family(): ShapeFamily
	{
		return $this->family;
	}

	/**
	 * @return array{filter: array<string, true>, function: array<string, true>}
	 */
	public function bareEngineCallables(): array
	{
		$defaults = new Defaults();

		return [
			'filter' => self::lowered(array_keys($defaults->getFilters())),
			'function' => self::lowered(array_keys($defaults->getFunctions())),
		];
	}

	/**
	 * @param array<int|string> $names
	 * @return array<string, true>
	 */
	private static function lowered(array $names): array
	{
		$lowered = [];
		foreach ($names as $name) {
			$lowered[strtolower((string) $name)] = true;
		}

		return $lowered;
	}

	/**
	 * The stock callables, with static targets for the entries Defaults::getFilters() wraps in closures when
	 * mbstring or nette/utils is missing.
	 */
	public function defaultCallables(): DefaultCallables
	{
		$defaults = new Defaults();

		return new DefaultCallables(
			$defaults->getFilters(),
			$defaults->getFunctions() + [
				'isLinkCurrent' => [Helpers::class, 'presenterIsLinkCurrent'],
				'isModuleCurrent' => [Helpers::class, 'presenterIsModuleCurrent'],
			],
			[
				'capitalize' => [Filters::class, 'capitalize'],
				'firstupper' => [Filters::class, 'firstUpper'],
				'lower' => [Filters::class, 'lower'],
				'upper' => [Filters::class, 'upper'],
				'webalize' => [Strings::class, 'webalize'],
			],
			[],
		);
	}

	/**
	 * @return list<TagArgument>
	 */
	public function parseTagArguments(string $argsSource): array
	{
		return MacroTokensArguments::parse($argsSource);
	}

}
