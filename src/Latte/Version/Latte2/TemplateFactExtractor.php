<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use InvalidArgumentException;
use Latte\CompileException;
use Latte\MacroTokens;
use Latte\RegexpException;
use Latte\Token;
use OriPhpstan\Nette\Latte\Includes\BlockBodyTracker;
use OriPhpstan\Nette\Latte\Includes\IncludePath;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\PathPattern;
use OriPhpstan\Nette\Latte\Includes\TemplateFacts;
use function in_array;
use function ltrim;
use function preg_match;
use function strlen;
use function strpos;
use function strrpos;
use function substr;
use function trim;

final class TemplateFactExtractor
{

	private const INCLUDE_FAMILY_TAGS = ['include', 'extends', 'layout', 'import', 'sandbox', 'embed', 'includeblock'];

	private const LAYOUT_TAGS = ['extends', 'layout'];

	/**
	 * The name Parser::parseMacroTag() gives {$expr} and {=$expr}, code the developer wrote directly, so no line
	 * macro.
	 */
	private const IMPLICIT_PRINT_TAG = '=';

	private ConfiguredParser $parsers;

	public function __construct(?ConfiguredParser $parsers = null)
	{
		$this->parsers = $parsers ?? new ConfiguredParser();
	}

	public function extract(string $latteSource, string $projectRelativePath): TemplateFacts
	{
		try {
			return $this->doExtract($latteSource, $projectRelativePath);
		} catch (CompileException | RegexpException | InvalidArgumentException $e) {
			return $this->empty();
		}
	}

	private function doExtract(string $latteSource, string $projectRelativePath): TemplateFacts
	{
		$tokens = $this->parsers->create()->parse($latteSource);

		$includeSites = [];
		$blockNames = [];
		$defineNames = [];
		$topLevelVars = [];
		$topLevelDefaults = [];
		$blockDeclaredVars = [];
		$blockDeclaredVarLines = [];
		$lineMacros = [];
		$layoutMode = null;
		$attributeBlocks = ['block' => [], 'define' => []];

		// 1-indexed column of the next token, counted over every token, so updated before the type check below.
		$column = 1;

		// A {varType} matches the innermost open {block}/{define}'s own top level only, as in DeclarationScanner.
		$blocks = new BlockBodyTracker();
		$enclosing = new EnclosingBlocks();

		foreach ($tokens as $index => $token) {
			$tokenColumn = $column;
			$lastNewlineOffset = strrpos($token->text, "\n");
			$column = $lastNewlineOffset === false
				? $column + strlen($token->text)
				: strlen($token->text) - $lastNewlineOffset;

			if ($token->type === Token::HTML_ATTRIBUTE_BEGIN && isset(MacroPairing::BLOCK_ATTRIBUTES[$token->name])) {
				$name = DeclarationScanner::blockName($token->value);
				if ($name !== '' && !DeclarationScanner::isDynamicName($name)) {
					$attributeBlocks[MacroPairing::BLOCK_ATTRIBUTES[$token->name]][] = $name;
				}
			}

			// n:attribute pairs emit no MACRO_TAG tokens, so tags inside <div n:if> count as top-level.
			if ($token->type !== Token::MACRO_TAG) {
				$enclosing->html($token, $blocks->depth());

				continue;
			}

			if ($token->closing) {
				$blocks->closing(MacroPairing::closesBody($token));
				$enclosing->leave($blocks->depth());

				continue;
			}

			// Every occurrence is recorded: two same-named tags on one line sit at different columns.
			if ($token->name !== '' && $token->name !== self::IMPLICIT_PRINT_TAG) {
				$lineMacros[$token->line][] = ['name' => $token->name, 'column' => $tokenColumn];
			}

			$opensBody = MacroPairing::opensBody($tokens, (int) $index);

			if (in_array($token->name, self::INCLUDE_FAMILY_TAGS, true)) {
				if ($layoutMode === null && in_array($token->name, self::LAYOUT_TAGS, true)) {
					$layoutMode = $this->layoutModeFor($token);
				}

				$site = $this->extractIncludeTarget($token, $projectRelativePath, $enclosing->current());
				if ($site !== null) {
					$includeSites[] = $site;
				}
			} elseif ($token->name === 'block') {
				$name = DeclarationScanner::blockName($token->value . $token->modifiers);
				if ($name !== '' && strpos($name, '$') === false) {
					$blockNames[] = $name;
				}

				if ($opensBody) {
					$blocks->enterBlockOrDefine($name);
					$enclosing->enter($name, $blocks->depth() + 1);
				}
			} elseif ($token->name === 'define') {
				$name = DeclarationScanner::blockName($token->value . $token->modifiers);
				if ($name !== '' && strpos($name, '$') === false) {
					$defineNames[] = $name;
				}

				if ($opensBody) {
					$blocks->enterBlockOrDefine($name);
					$enclosing->enter($name, $blocks->depth() + 1);
				}
			} elseif ($token->name === 'var' && $blocks->depth() === 0) {
				foreach ($this->scanTopLevelVarLiterals($token->value . $token->modifiers) as $varName => $type) {
					$topLevelVars[$varName] = $type;
				}
			} elseif ($token->name === 'default' && $blocks->depth() === 0) {
				foreach ($this->scanTopLevelDefaultNames($token->value . $token->modifiers) as $varName) {
					$topLevelDefaults[] = $varName;
				}
			} elseif ($token->name === 'varType' && $blocks->isAtOwnTopLevel()) {
				$entry = $this->scanBlockVarType($token->value . $token->modifiers);
				$frame = $blocks->currentFrame();
				if ($entry !== null && $frame !== null) {
					[$varName, $type] = $entry;
					$blockDeclaredVars[$frame['name']][$varName] = $type;
					$blockDeclaredVarLines[$frame['name']][$varName] = $token->line;
				}
			}

			$blocks->advance($opensBody);
		}

		return new TemplateFacts(
			$includeSites,
			[...$blockNames, ...$attributeBlocks['block']],
			[...$defineNames, ...$attributeBlocks['define']],
			$topLevelVars,
			$topLevelDefaults,
			$blockDeclaredVars,
			$blockDeclaredVarLines,
			$lineMacros,
			$layoutMode,
		);
	}

	/**
	 * The layout mode a {layout} declares: none and auto produce no include site but decide whether the
	 * presenter's auto-layout lookup runs.
	 *
	 * @return TemplateFacts::LAYOUT_MODE_*
	 */
	private function layoutModeFor(Token $token): string
	{
		$args = trim($token->value);

		if ($args === TemplateFacts::LAYOUT_MODE_NONE) {
			return TemplateFacts::LAYOUT_MODE_NONE;
		}

		if ($args === TemplateFacts::LAYOUT_MODE_AUTO) {
			return TemplateFacts::LAYOUT_MODE_AUTO;
		}

		return TemplateFacts::LAYOUT_MODE_DECLARED;
	}

	/**
	 * @param string|null $enclosingBlock null for one known only at runtime
	 */
	private function extractIncludeTarget(
		Token $token,
		string $projectRelativePath,
		?string $enclosingBlock
	): ?IncludeTarget
	{
		$tag = $token->name;

		if (($tag === 'extends' || $tag === 'layout') && in_array(trim($token->value), ['none', 'auto'], true)) {
			return null;
		}

		// Not reconcatenated with the modifiers, which stay escape filters here: fetchWord() would swallow them.
		$tokens = new MacroTokens($token->value);

		if ($tag === 'include' || $tag === 'embed') {
			$fetched = $tokens->fetchWordWithModifier($tag === 'include' ? ['block', 'file', '#'] : ['block', 'file']);
			if ($fetched === null) {
				return null;
			}

			[$name, $mod] = $fetched;
			$isBlockMode = $mod === 'block' || $mod === '#'
				|| ($mod === null && preg_match('~^[\w-]+$~D', $name) === 1);
		} else {
			$name = $tokens->fetchWord();
			if ($name === null) {
				return null;
			}

			$isBlockMode = false;
		}

		// BlockMacros::macroInclude(): `{include block from file}` renders the block of a new template of the file.
		$from = null;
		if ($tag === 'include' && $isBlockMode && $tokens->nextToken('from') !== null) {
			$tokens->nextToken(MacroTokens::T_WHITESPACE);
			$from = $tokens->fetchWord();
			if ($from === null) {
				return null;
			}
		}

		$argsSource = trim($tokens->joinAll());

		if ($from !== null) {
			return $this->blockFromSite(
				$tag,
				trim($name),
				trim($from),
				$argsSource,
				$token->line,
				$projectRelativePath,
			);
		}

		$word = ltrim(trim($name), '#');
		if ($isBlockMode && $tag === 'include' && in_array($word, IncludeTarget::ENCLOSING_WORDS, true)) {
			return IncludeTarget::ofEnclosingBlock($tag, $word, $enclosingBlock, $argsSource, $token->line);
		}

		$patterns = self::patterns(trim($name));
		if (PathPattern::isComputed($name, $patterns)) {
			return new IncludeTarget(
				$tag,
				IncludeTarget::KIND_DYNAMIC,
				trim($name),
				null,
				$argsSource,
				$token->line,
				null,
				null,
				$isBlockMode ? [] : $patterns,
			);
		}

		if ($isBlockMode) {
			$rawTarget = ltrim(PathPattern::exact($patterns) ?? $this->dequote(trim($name)), '#');

			return new IncludeTarget(
				$tag,
				IncludeTarget::KIND_STATIC_BLOCK,
				$rawTarget,
				null,
				$argsSource,
				$token->line,
			);
		}

		$literal = PathPattern::exact($patterns) ?? $this->dequote(trim($name));
		$resolvedPath = IncludePath::normalize($projectRelativePath, $literal);

		return new IncludeTarget(
			$tag,
			IncludeTarget::KIND_STATIC_FILE,
			$literal,
			$resolvedPath,
			$argsSource,
			$token->line,
		);
	}

	/**
	 * @return list<string>
	 */
	private static function patterns(string $word): array
	{
		return PathPattern::ofExpression(self::isExpression($word) ? $word : '"' . $word . '"');
	}

	/**
	 * Whether PhpWriter::formatWord() takes the word as PHP, not as the inside of a double-quoted string.
	 */
	private static function isExpression(string $word): bool
	{
		return preg_match('~^[$([]|[\'" ]|^[\w\\\\]{3,}::[A-Z][A-Za-z0-9_]{2,}$~D', $word) === 1;
	}

	private function blockFromSite(
		string $tag,
		string $block,
		string $file,
		string $argsSource,
		int $line,
		string $projectRelativePath
	): IncludeTarget
	{
		$patterns = self::patterns($file);
		$blockName = PathPattern::isComputed($block, self::patterns($block)) ? null : ltrim(
			$this->dequote($block),
			'#',
		);
		if ($blockName === null || PathPattern::isComputed($file, $patterns)) {
			return new IncludeTarget(
				$tag,
				IncludeTarget::KIND_DYNAMIC,
				$file,
				null,
				$argsSource,
				$line,
				$blockName,
				null,
				$patterns,
			);
		}

		$literal = PathPattern::exact($patterns) ?? $this->dequote($file);

		return new IncludeTarget(
			$tag,
			IncludeTarget::KIND_STATIC_FILE,
			$literal,
			IncludePath::normalize($projectRelativePath, $literal),
			$argsSource,
			$line,
			$blockName,
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function scanTopLevelVarLiterals(string $value): array
	{
		$result = [];
		$tokens = new MacroTokens($value);

		$expectingName = true;
		$hasType = false;
		$skip = false;
		$name = null;

		while ($tokens->nextToken() !== null) {
			if (
				$expectingName
				&& $tokens->isCurrent(MacroTokens::T_SYMBOL)
				&& ($tokens->isNext(',', '=>', '=') || !$tokens->isNext(...MacroTokens::SIGNIFICANT))
			) {
				// deprecated bare variable name (no leading $) - not a literal-typed declaration we track
				$skip = true;
				$expectingName = false;
			} elseif ($expectingName && !$hasType && $tokens->isCurrent(MacroTokens::T_SYMBOL, '?', 'null', '\\')) {
				$tokens->nextToken();
				while ($tokens->nextValue(MacroTokens::T_SYMBOL, '\\', '|', '[', ']', 'null') !== null) {
				}

				$hasType = true;

				continue;
			} elseif ($expectingName && $tokens->isCurrent(MacroTokens::T_SYMBOL, MacroTokens::T_VARIABLE)) {
				$name = ltrim((string) $tokens->currentValue(), '$');
				$expectingName = false;
			} elseif (!$skip && !$hasType && $name !== null && $tokens->isCurrent('=') && $tokens->depth === 0) {
				$result[$name] = $this->classifyLiteralType($tokens);
			} elseif ($tokens->isCurrent(',', ';') && $tokens->depth === 0) {
				$expectingName = true;
				$hasType = false;
				$skip = false;
				$name = null;
			}
		}

		return $result;
	}

	/**
	 * @return list<string> every top-level {default} name, typed or not; DeclarationScanner records the typed ones only
	 */
	private function scanTopLevelDefaultNames(string $value): array
	{
		$names = [];
		$tokens = new MacroTokens($value);

		$expectingName = true;
		$hasType = false;

		while ($tokens->nextToken() !== null) {
			if (
				$expectingName
				&& $tokens->isCurrent(MacroTokens::T_SYMBOL)
				&& ($tokens->isNext(',', '=>', '=') || !$tokens->isNext(...MacroTokens::SIGNIFICANT))
			) {
				// deprecated bare variable name (no leading $)
				$names[] = (string) $tokens->currentValue();
				$expectingName = false;
			} elseif ($expectingName && !$hasType && $tokens->isCurrent(MacroTokens::T_SYMBOL, '?', 'null', '\\')) {
				$tokens->nextToken();
				while ($tokens->nextValue(MacroTokens::T_SYMBOL, '\\', '|', '[', ']', 'null') !== null) {
				}

				$hasType = true;

				continue;
			} elseif ($expectingName && $tokens->isCurrent(MacroTokens::T_SYMBOL, MacroTokens::T_VARIABLE)) {
				$names[] = ltrim((string) $tokens->currentValue(), '$');
				$expectingName = false;
			} elseif ($tokens->isCurrent(',', ';') && $tokens->depth === 0) {
				$expectingName = true;
				$hasType = false;
			}
		}

		return $names;
	}

	/**
	 * Reads the type and the variable of a {varType}, as DeclarationScanner::scanVarType(); the caller
	 * reconcatenates the modifiers, which hold the '|' of a union type.
	 *
	 * @return array{string, string}|null
	 */
	private function scanBlockVarType(string $value): ?array
	{
		$tokens = new MacroTokens($value);
		$type = trim($tokens->joinUntil(MacroTokens::T_VARIABLE));
		$variable = $tokens->nextValue(MacroTokens::T_VARIABLE);

		if ($type === '' || $variable === null) {
			return null;
		}

		return [ltrim($variable, '$'), $type];
	}

	private function classifyLiteralType(MacroTokens $tokens): string
	{
		if ($tokens->nextToken(...MacroTokens::SIGNIFICANT) === null) {
			return 'mixed';
		}

		if ($tokens->isCurrent('[')) {
			return 'array';
		}

		$isLastToken = $tokens->isNext(',', ';') || !$tokens->isNext(...MacroTokens::SIGNIFICANT);
		if (!$isLastToken) {
			return 'mixed';
		}

		if ($tokens->isCurrent(MacroTokens::T_NUMBER)) {
			return strpos((string) $tokens->currentValue(), '.') === false ? 'int' : 'float';
		}

		if ($tokens->isCurrent(MacroTokens::T_STRING)) {
			return 'string';
		}

		if ($tokens->isCurrent('true', 'TRUE', 'false', 'FALSE')) {
			return 'bool';
		}

		return 'mixed';
	}

	private function dequote(string $value): string
	{
		$length = strlen($value);
		if ($length >= 2 && ($value[0] === "'" || $value[0] === '"') && $value[$length - 1] === $value[0]) {
			return (string) substr($value, 1, -1);
		}

		return $value;
	}

	private function empty(): TemplateFacts
	{
		return new TemplateFacts([], [], [], [], [], [], [], []);
	}

}
