<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version;

use OriPhpstan\Nette\Latte\Includes\TagArgument;

/**
 * Every step that reads Latte's own API or depends on the shape of its generated code; compile() yields the code
 * and the facts of one parse, extractFacts() the facts only.
 */
interface LatteVersionAdapter
{

	public function compile(string $source, string $className, string $relativePath): CompiledTemplate;

	public function extractFacts(string $source, string $relativePath): ExtractedFacts;

	/** What the extracted facts depend on beyond the source and the installed line: the harvested engine. */
	public function factsSalt(): string;

	/** PCRE matching one generated line's source-position marker, the source line in a named group <line>. */
	public function lineMarkerPattern(): string;

	public function family(): ShapeFamily;

	/**
	 * The stock filters and functions of the installed line, which the compiled code can call without any
	 * registration.
	 */
	public function defaultCallables(): DefaultCallables;

	/**
	 * @return array{filter: array<string, true>, function: array<string, true>}
	 */
	public function bareEngineCallables(): array;

	/**
	 * @return list<TagArgument> the argument list of an include-family tag (IncludeTarget::getArgsSource()), split the
	 *     way the installed line tokenizes it
	 */
	public function parseTagArguments(string $argsSource): array;

}
