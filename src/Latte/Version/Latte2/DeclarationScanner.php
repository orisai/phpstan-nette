<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use InvalidArgumentException;
use Latte\CompileException;
use Latte\MacroTokens;
use Latte\RegexpException;
use Latte\Token;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Declarations\VarTypePlacement;
use OriPhpstan\Nette\Latte\Includes\BlockBodyTracker;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function array_unshift;
use function count;
use function end;
use function explode;
use function in_array;
use function ltrim;
use function sha1;
use function strpos;
use function trim;

final class DeclarationScanner
{

	private const HEAD_ALLOWED_TAGS = [
		'import',
		'extends',
		'layout',
		'contentType',
		'parameters',
		'varType',
		'varPrint',
		'templateType',
		'templatePrint',
	];

	private const IMPLICIT_PRINT_TAG = '=';

	/**
	 * n:inner-foreach differs from n:foreach only in whether the element itself is repeated; both
	 * compile to a Foreach_ binding the same variables.
	 */
	private const FOREACH_ATTRIBUTES = ['n:foreach', 'n:inner-foreach'];

	/** @var array<string, Declarations> */
	private array $memo = [];

	private ConfiguredParser $parsers;

	public function __construct(?ConfiguredParser $parsers = null)
	{
		$this->parsers = $parsers ?? new ConfiguredParser();
	}

	public function scan(string $latteSource): Declarations
	{
		$key = sha1($latteSource);
		if (array_key_exists($key, $this->memo)) {
			return $this->memo[$key];
		}

		try {
			$declarations = $this->doScan($latteSource);
		} catch (CompileException | RegexpException | InvalidArgumentException $e) {
			// The compiler reports the parse error of the same source.
			$declarations = $this->empty();
		}

		return $this->memo[$key] = $declarations;
	}

	private function doScan(string $latteSource): Declarations
	{
		$tokens = $this->parsers->create()->parse($latteSource);

		$inHead = true;
		$templateTypeClass = null;
		$templateTypeLine = null;
		$headerVarTypes = [];
		$headerVarTypeLines = [];
		$midFileVarTypes = [];
		$typedVars = [];
		$typedDefaults = [];
		$parameters = null;
		$defineParams = [];
		$defineParamDefaults = [];
		// [token index, name, type, line, inside a block body] per mid-file {varType} whose placement is checked; a
		// block-body one is the block's input contract, exempt like a header one.
		$placementCandidates = [];
		$blocks = new BlockBodyTracker();
		// Body depth of every open construct Latte compiles to its own method; the tracker's named-block stack ignores
		// a dynamically named block.
		/** @var list<int> $ownMethodBodyDepths */
		$ownMethodBodyDepths = [];

		foreach ($tokens as $index => $token) {
			if ($inHead && !$this->keepsHead($token)) {
				$inHead = false;
			}

			if ($token->type !== Token::MACRO_TAG) {
				continue;
			}

			// A closing tag carries no arguments, so none of the cases below can match one.
			if ($token->closing) {
				$blocks->closing(MacroPairing::closesBody($token));
				$ownMethodBodyDepths = $this->popClosedBodies($ownMethodBodyDepths, $blocks->depth());

				continue;
			}

			$opensBody = MacroPairing::opensBody($tokens, (int) $index);

			// Latte's tag regex can misparse "|" inside args (e.g. "int|null $x") as a
			// {tag args|modifier} filter suffix; every vendor handler reconcatenates it first.
			$value = $token->value . $token->modifiers;

			switch ($token->name) {
				case 'templateType':
					if ($templateTypeClass === null) {
						$templateTypeClass = ltrim(trim($value), '\\');
						$templateTypeLine = $token->line;
					}

					break;
				case 'varType':
					$entry = $this->scanVarType($value);
					if ($entry !== null) {
						[$name, $type] = $entry;
						if ($inHead) {
							$headerVarTypes[$name] = $type;
							$headerVarTypeLines[$name] = $token->line;
						} else {
							$midFileVarTypes[] = [$name, $type, $token->line];
							if (!$blocks->isAtOwnTopLevel()) {
								$placementCandidates[] = [
									(int) $index,
									$name,
									$type,
									$token->line,
									$ownMethodBodyDepths !== [],
								];
							}
						}
					}

					break;
				case 'var':
					foreach ($this->scanVarDeclarations($value, $token->line) as [$varName, $varTypeName, $varLine]) {
						if ($varTypeName !== null) {
							$typedVars[] = [$varName, $varTypeName, $varLine];
						}
					}

					break;
				case 'default':
					foreach ($this->scanVarDeclarations($value, $token->line) as [$varName, $varTypeName, $varLine]) {
						if ($varTypeName !== null) {
							$typedDefaults[] = [$varName, $varTypeName, $varLine];
						}
					}

					break;
				case 'parameters':
					if ($parameters === null) {
						$parameters = [];
					}

					foreach ($this->scanParameters($value, $token->line) as $entry) {
						$parameters[] = $entry;
					}

					break;
				case 'block':
				case 'define':
					// {block} never carries params: only its name is needed, for DeclarationInjector to treat {block} and
					// {define} methods alike.
					[$defineName, $defineBlockParams, $defineBlockParamDefaults] = $this->scanDefine($value);
					if ($defineName !== '') {
						$defineParams[$defineName] = $defineBlockParams;
						$defineParamDefaults[$defineName] = $defineBlockParamDefaults;
					}

					if ($opensBody) {
						$blocks->enterBlockOrDefine($defineName);
						// An anonymous {block} compiles inline into main(); a named one, dynamic too, gets its own method.
						if ($defineName !== '') {
							$ownMethodBodyDepths[] = $blocks->depth() + 1;
						}
					}

					break;
				case 'snippet':
				case 'snippetArea':
					// A snippet declares no params, but its body is a method of its own like a {block}'s, unless it is
					// dynamically named.
					if ($opensBody) {
						[$snippetName] = $this->scanDefine($value);
						$dynamic = $token->name === 'snippet' && self::isDynamicName($snippetName);
						if ($snippetName !== '' && !$dynamic) {
							$ownMethodBodyDepths[] = $blocks->depth() + 1;
						}
					}

					break;
			}

			$blocks->advance($opensBody);
		}

		// A header {varType} or {parameters} name is a real parameter, known from the first line.
		$headerNames = array_keys($headerVarTypes);
		foreach ($parameters ?? [] as [, $paramName]) {
			$headerNames[] = $paramName;
		}

		return new Declarations(
			$templateTypeClass,
			$templateTypeLine,
			$headerVarTypes,
			$headerVarTypeLines,
			$midFileVarTypes,
			$typedVars,
			$typedDefaults,
			$parameters,
			$defineParams,
			$defineParamDefaults,
			$this->resolvePlacements($tokens, $placementCandidates, $headerNames),
		);
	}

	private function keepsHead(Token $token): bool
	{
		return $token->type === Token::COMMENT
			|| ($token->type === Token::MACRO_TAG && in_array($token->name, self::HEAD_ALLOWED_TAGS, true))
			|| ($token->type === Token::TEXT && trim($token->text) === '');
	}

	/**
	 * @return array{string, string}|null
	 */
	private function scanVarType(string $value): ?array
	{
		$tokens = new MacroTokens($value);
		$type = trim($tokens->joinUntil(MacroTokens::T_VARIABLE));
		$variable = $tokens->nextValue(MacroTokens::T_VARIABLE);

		if ($type === '' || $variable === null) {
			return null;
		}

		return [ltrim($variable, '$'), $type];
	}

	/**
	 * Resolves the anchor of every {varType} run: the first construct after it that is neither another {varType}
	 * nor filler; PHPStan's differentVariable/variableNotFound split keys on the run.
	 *
	 * @param array<int, Token> $tokens
	 * @param list<array{int, string, string, int, bool}> $candidates
	 * @param list<string> $headerNames
	 * @return list<VarTypePlacement>
	 */
	private function resolvePlacements(array $tokens, array $candidates, array $headerNames): array
	{
		$anchorIndexes = [];
		$runSizes = [];
		foreach ($candidates as $position => [$index]) {
			$next = $this->nextAnchorIndex($tokens, $index);
			$anchorIndexes[$position] = $next;
			$runSizes[$next ?? -1] = ($runSizes[$next ?? -1] ?? 0) + 1;
		}

		// Computed at most once per template, and only for one that actually has an anchorless
		// mid-file {varType} - a template with none never pays for the extra pass.
		$assignedNames = false;

		$placements = [];
		foreach ($candidates as $position => [$index, $name, $type, $line, $insideBlockBody]) {
			$nextIndex = $anchorIndexes[$position];
			$described = $nextIndex === null
				? ['kind' => null, 'line' => null, 'bound' => null, 'label' => 'the end of the template']
				: $this->describeAnchor($tokens, $nextIndex);

			if ($described['kind'] === null && $assignedNames === false) {
				$assignedNames = $this->scanAssignedNames($tokens);
			}

			// As processAssign()'s `!$scope->hasVariableType($key)->no()` guard, a name known before the tag is accepted;
			// processForeach() has no such guard.
			$knownBeforeTag = $described['kind'] !== null
				&& $described['kind'] !== VarTypePlacement::ANCHOR_FOREACH
				&& $described['bound'] !== null
				&& !in_array($name, $described['bound'], true)
				&& $this->isNameBoundBefore($tokens, $index, $name, $headerNames);

			$placements[] = new VarTypePlacement(
				$name,
				$type,
				$line,
				$described['kind'],
				$described['line'],
				$described['label'],
				$described['bound'],
				$runSizes[$nextIndex ?? -1],
				$described['kind'] === null && $assignedNames !== false && !in_array($name, $assignedNames, true),
				$knownBeforeTag,
				$insideBlockBody,
			);
		}

		return $placements;
	}

	/**
	 * Whether the name is bound before the index, by a header parameter or an earlier assignment; an opaque
	 * {php}/{do} body counts as binding it.
	 *
	 * @param array<int, Token> $tokens
	 * @param list<string> $headerNames
	 */
	private function isNameBoundBefore(array $tokens, int $beforeIndex, string $name, array $headerNames): bool
	{
		if (in_array($name, $headerNames, true)) {
			return true;
		}

		foreach ($tokens as $index => $token) {
			if ($index >= $beforeIndex) {
				break;
			}

			if (
				$token->type === Token::HTML_ATTRIBUTE_BEGIN
				&& in_array($token->name, self::FOREACH_ATTRIBUTES, true)
				&& $token->value !== null
				&& in_array($name, $this->scanForeachBindings($token->value), true)
			) {
				return true;
			}

			if ($token->type !== Token::MACRO_TAG || $token->closing) {
				continue;
			}

			$described = $this->describeAnchor($tokens, $index);
			if ($described['kind'] === null) {
				continue;
			}

			if ($described['bound'] === null || in_array($name, $described['bound'], true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The names bound anywhere in the template, which tell a misplaced local {varType} from the one of a parameter
	 * that lost its header position.
	 *
	 * @param array<int, Token> $tokens
	 * @return list<string>|false false when an opaque {php}/{do} body makes the answer unknown
	 */
	private function scanAssignedNames(array $tokens)
	{
		$names = [];
		foreach ($tokens as $index => $token) {
			if (
				$token->type === Token::HTML_ATTRIBUTE_BEGIN
				&& in_array($token->name, self::FOREACH_ATTRIBUTES, true)
				&& $token->value !== null
			) {
				foreach ($this->scanForeachBindings($token->value) as $name) {
					$names[$name] = true;
				}

				continue;
			}

			if ($token->type !== Token::MACRO_TAG || $token->closing) {
				continue;
			}

			$described = $this->describeAnchor($tokens, $index);
			if ($described['kind'] === null) {
				continue;
			}

			if ($described['bound'] === null) {
				return false;
			}

			foreach ($described['bound'] as $name) {
				$names[$name] = true;
			}
		}

		return array_keys($names);
	}

	/**
	 * @param array<int, Token> $tokens
	 */
	private function nextAnchorIndex(array $tokens, int $index): ?int
	{
		$count = count($tokens);
		for ($i = $index + 1; $i < $count; $i++) {
			$token = $tokens[$i];
			if ($token->type === Token::COMMENT) {
				continue;
			}

			if ($token->type === Token::TEXT && trim($token->text) === '') {
				continue;
			}

			if ($token->type === Token::MACRO_TAG && $token->name === 'varType' && !$token->closing) {
				continue;
			}

			return $i;
		}

		return null;
	}

	/**
	 * @param array<int, Token> $tokens
	 * @return array{kind: VarTypePlacement::ANCHOR_*|null, line: int|null, bound: list<string>|null, label: string}
	 */
	private function describeAnchor(array $tokens, int $index): array
	{
		$token = $tokens[$index];

		if ($token->type === Token::HTML_TAG_BEGIN) {
			$foreachArgs = $this->findForeachAttribute($tokens, $index);
			if ($foreachArgs !== null) {
				return [
					'kind' => VarTypePlacement::ANCHOR_FOREACH,
					'line' => $token->line,
					'bound' => $this->scanForeachBindings($foreachArgs),
					'label' => '<' . $token->name . '>',
				];
			}

			return ['kind' => null, 'line' => null, 'bound' => null, 'label' => '<' . $token->name . '>'];
		}

		if ($token->type !== Token::MACRO_TAG) {
			return ['kind' => null, 'line' => null, 'bound' => null, 'label' => 'template output'];
		}

		if ($token->closing) {
			return ['kind' => null, 'line' => null, 'bound' => null, 'label' => '{/' . $token->name . '}'];
		}

		$label = $token->name === self::IMPLICIT_PRINT_TAG ? 'an output tag' : '{' . $token->name . '}';
		$value = $token->value . $token->modifiers;

		switch ($token->name) {
			case 'var':
			case 'default':
				$bound = [];
				foreach ($this->scanVarDeclarations($value, $token->line) as [$name]) {
					$bound[] = $name;
				}

				return ['kind' => VarTypePlacement::ANCHOR_ASSIGN, 'line' => $token->line, 'bound' => $bound, 'label' => $label];
			case 'capture':
				$captured = $this->scanFirstVariable($value);

				return [
					'kind' => VarTypePlacement::ANCHOR_CAPTURE,
					'line' => $token->line,
					'bound' => $captured === null ? null : [$captured],
					'label' => $label,
				];
			case 'foreach':
				return [
					'kind' => VarTypePlacement::ANCHOR_FOREACH,
					'line' => $token->line,
					'bound' => $this->scanForeachBindings($value),
					'label' => $label,
				];
			case 'php':
			case 'do':
				// An assignment not reducible to `$name = ...` binds an unresolvable set, never name-checked.
				$assigned = $this->scanSimpleAssignTarget($value);

				return [
					'kind' => VarTypePlacement::ANCHOR_ASSIGN,
					'line' => $token->line,
					'bound' => $assigned === null ? null : [$assigned],
					'label' => $label,
				];
		}

		return ['kind' => null, 'line' => null, 'bound' => null, 'label' => $label];
	}

	/**
	 * The n:foreach or n:inner-foreach attribute of the element at the index, which makes the element an anchor
	 * like a {foreach}.
	 *
	 * @param array<int, Token> $tokens
	 */
	private function findForeachAttribute(array $tokens, int $index): ?string
	{
		$count = count($tokens);
		for ($i = $index + 1; $i < $count; $i++) {
			$token = $tokens[$i];
			if ($token->type === Token::HTML_TAG_END || $token->type === Token::HTML_TAG_BEGIN) {
				return null;
			}

			if (
				$token->type === Token::HTML_ATTRIBUTE_BEGIN
				&& in_array($token->name, self::FOREACH_ATTRIBUTES, true)
				&& $token->value !== null
			) {
				return $token->value;
			}
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	private function scanForeachBindings(string $value): array
	{
		$tokens = new MacroTokens($value);

		$iterateeTokens = 0;
		$iterateeVariable = null;
		$bound = [];
		$seenAs = false;
		while ($tokens->nextToken() !== null) {
			if (!$seenAs && $tokens->depth === 0 && $tokens->isCurrent('as')) {
				$seenAs = true;

				continue;
			}

			if (!$seenAs) {
				if (!$tokens->isCurrent(...MacroTokens::SIGNIFICANT)) {
					continue;
				}

				$iterateeTokens++;
				if ($tokens->isCurrent(MacroTokens::T_VARIABLE)) {
					$iterateeVariable = ltrim((string) $tokens->currentValue(), '$');
				}

				continue;
			}

			// Key and value are collected into one flat set: every name the loop binds is equally
			// valid to declare, and the message lists them all anyway.
			if ($tokens->isCurrent(MacroTokens::T_VARIABLE)) {
				$bound[] = ltrim((string) $tokens->currentValue(), '$');
			}
		}

		// Only a bare variable names the iterable, as in WrongVariableNameInVarTagRule.
		if ($iterateeTokens === 1 && $iterateeVariable !== null) {
			array_unshift($bound, $iterateeVariable);
		}

		return $bound;
	}

	private function scanFirstVariable(string $value): ?string
	{
		$tokens = new MacroTokens($value);
		$variable = $tokens->nextValue(MacroTokens::T_VARIABLE);

		return $variable === null ? null : ltrim($variable, '$');
	}

	private function scanSimpleAssignTarget(string $value): ?string
	{
		$tokens = new MacroTokens($value);
		if (!$tokens->isNext(MacroTokens::T_VARIABLE)) {
			return null;
		}

		$variable = (string) $tokens->nextValue(MacroTokens::T_VARIABLE);
		if ($tokens->nextToken('=') === null) {
			return null;
		}

		return ltrim($variable, '$');
	}

	/**
	 * @return array<int, array{string, string|null, int}>
	 */
	private function scanVarDeclarations(string $value, int $line): array
	{
		$entries = [];
		$tokens = new MacroTokens($value);

		$expectingName = true;
		$hasType = false;
		$type = null;
		$name = null;

		while ($tokens->nextToken() !== null) {
			if (
				$expectingName
				&& $tokens->isCurrent(MacroTokens::T_SYMBOL)
				&& ($tokens->isNext(',', '=>', '=') || !$tokens->isNext(...MacroTokens::SIGNIFICANT))
			) {
				// deprecated bare variable name (no leading $) - always untyped, so it only ever
				// contributes to the anchor's BOUND-variable set, never to typedVars/typedDefaults
				$name = $tokens->currentValue();
				$expectingName = false;
			} elseif ($expectingName && !$hasType && $tokens->isCurrent(MacroTokens::T_SYMBOL, '?', 'null', '\\')) {
				$type = $tokens->currentValue();
				while (($piece = $tokens->nextValue(MacroTokens::T_SYMBOL, '\\', '|', '[', ']', 'null')) !== null) {
					$type .= $piece;
				}

				$hasType = true;

				continue;
			} elseif ($expectingName && $tokens->isCurrent(MacroTokens::T_SYMBOL, MacroTokens::T_VARIABLE)) {
				$name = ltrim((string) $tokens->currentValue(), '$');
				$expectingName = false;
			} elseif ($tokens->isCurrent(',', ';') && $tokens->depth === 0) {
				if ($name !== null) {
					$entries[] = [$name, $type, $line];
				}

				$name = null;
				$type = null;
				$expectingName = true;
				$hasType = false;
			}
		}

		if ($name !== null) {
			$entries[] = [$name, $type, $line];
		}

		return $entries;
	}

	/**
	 * @return array<int, array{string|null, string, string|null, int}>
	 */
	private function scanParameters(string $value, int $line): array
	{
		$tokens = new MacroTokens($value);
		$params = [];

		while ($tokens->isNext(...MacroTokens::SIGNIFICANT)) {
			$type = $this->scanTypePrefix($tokens);
			$name = ltrim($tokens->consumeValue(MacroTokens::T_VARIABLE), '$');
			$default = $tokens->nextToken('=') !== null
				? trim($tokens->joinUntilSameDepth(','))
				: null;

			$params[] = [$type, $name, $default, $line];

			if ($tokens->nextToken(',') === null) {
				break;
			}
		}

		return $params;
	}

	/**
	 * @return array{string, array<int, array{string|null, string}>, array<string, true>}
	 */
	private function scanDefine(string $value): array
	{
		$tokens = new MacroTokens($value);
		$fetched = $tokens->fetchWordWithModifier('local');
		$name = $fetched === null ? '' : self::blockNameWord($fetched[0]);

		$params = [];
		$defaults = [];
		while ($tokens->isNext(...MacroTokens::SIGNIFICANT)) {
			$type = $this->scanTypePrefix($tokens);
			$paramName = ltrim($tokens->consumeValue(MacroTokens::T_VARIABLE), '$');
			if ($tokens->nextToken('=') !== null) {
				$tokens->joinUntilSameDepth(',');
				$defaults[$paramName] = true;
			}

			$params[] = [$type, $paramName];

			if ($tokens->nextToken(',') === null) {
				break;
			}
		}

		return [$name, $params, $defaults];
	}

	/**
	 * Drops the open own-method bodies the closed tag ended, against the depth BlockBodyTracker has decremented.
	 *
	 * @param list<int> $bodyDepths
	 * @return list<int>
	 */
	private function popClosedBodies(array $bodyDepths, int $depth): array
	{
		while ($bodyDepths !== [] && end($bodyDepths) > $depth) {
			array_pop($bodyDepths);
		}

		return $bodyDepths;
	}

	/**
	 * The block name of a word, which stops at a filter: {block foo|upper} names foo, {block |striptags|trim} is
	 * anonymous.
	 */
	public static function blockNameWord(string $word): string
	{
		return ltrim(trim(explode('|', $word, 2)[0]), '#');
	}

	/** The name of a {block} or {define}, its `local` dropped; empty for none. */
	public static function blockName(string $args): string
	{
		$fetched = (new MacroTokens($args))->fetchWordWithModifier('local');

		return $fetched === null ? '' : self::blockNameWord($fetched[0]);
	}

	/** Whether Latte cannot resolve the name at compile time, as BlockMacros::isDynamic(). */
	public static function isDynamicName(string $name): bool
	{
		return strpos($name, '$') !== false || strpos($name, ' ') !== false;
	}

	private function scanTypePrefix(MacroTokens $tokens): ?string
	{
		$type = $tokens->nextValue(MacroTokens::T_SYMBOL, '?', 'null', '\\');
		if ($type === null) {
			return null;
		}

		while (($piece = $tokens->nextValue(MacroTokens::T_SYMBOL, '\\', '|', '[', ']', 'null')) !== null) {
			$type .= $piece;
		}

		return $type;
	}

	private function empty(): Declarations
	{
		return new Declarations(null, null, [], [], [], [], [], null, [], [], []);
	}

}
