<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use InvalidArgumentException;
use Latte\CompileException;
use Latte\MacroTokens;
use Latte\RegexpException;
use Latte\Token;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use OriPhpstan\Nette\Latte\Forms\FormFrames;
use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use function array_key_last;
use function array_pop;
use function array_splice;
use function count;
use function explode;
use function in_array;
use function is_string;
use function preg_split;
use function strpos;
use function strtolower;
use function trim;

/**
 * Reads the {form}/{formContext}/<form n:name> scopes of a Latte 2 template and the control references in and outside
 * them with their {formContainer} path; nothing is resolved, a name that is not a literal is null.
 */
final class FormSiteScanner
{

	private const HTML_TAG_FORM = 'form';

	private const MACRO_FORM = 'form';

	private const MACRO_FORM_CONTEXT = 'formContext';

	private const MACRO_FORM_CONTAINER = 'formContainer';

	private const MACRO_INPUT = 'input';

	private const MACRO_INPUT_ERROR = 'inputError';

	private const MACRO_LABEL = 'label';

	private const MACRO_IFSET = 'ifset';

	private const MACRO_IF = 'if';

	private const MACROS_ELSE = ['else', 'elseif', 'elseifset'];

	private const ATTRIBUTE_NAME = MacroPairing::N_ATTRIBUTE_PREFIX . 'name';

	private const HTML_TAG_LABEL = 'label';

	private const ATTRIBUTE_LABEL = MacroPairing::N_ATTRIBUTE_PREFIX . self::MACRO_LABEL;

	private const ATTRIBUTE_FORM_CONTAINER = MacroPairing::N_ATTRIBUTE_PREFIX . self::MACRO_FORM_CONTAINER;

	private const ATTRIBUTE_IFSET = MacroPairing::N_ATTRIBUTE_PREFIX . self::MACRO_IFSET;

	private const ATTRIBUTE_IF = MacroPairing::N_ATTRIBUTE_PREFIX . self::MACRO_IF;

	private const MACRO_BLOCK = 'block';

	private const MACRO_DEFINE = 'define';

	/**
	 * The closer of a {form}/{formContainer} scope, its closing macro tag or {/}; an n:name/n:formContainer scope
	 * closes at its host element's closing tag.
	 */
	private const CLOSER_MACRO = 'macro';

	private const CLOSER_HTML = 'html';

	/**
	 * Latte\Helpers::$emptyElements, the elements Latte\Compiler::processHtmlTagEnd() closes at their own '>';
	 * mirrored, as Latte\Helpers is internal.
	 */
	private const VOID_ELEMENTS = [
		'img' => true, 'hr' => true, 'br' => true, 'input' => true, 'meta' => true, 'area' => true,
		'embed' => true, 'keygen' => true, 'source' => true, 'base' => true, 'col' => true,
		'link' => true, 'param' => true, 'basefont' => true, 'frame' => true, 'isindex' => true,
		'wbr' => true, 'command' => true, 'track' => true,
	];

	/**
	 * PHP's own interpolation in a double-quoted string, which Latte 2's PhpWriter::formatWord() wraps every
	 * unquoted word in: the complex {$...} syntax and the simple $name, $name[key] and $name->prop syntax.
	 */
	private const INTERPOLATION_PATTERN = '~\{\$[^{}]*+\}|\$[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*+(?:\[[^\]]*+\]|->[a-zA-Z_][a-zA-Z0-9_]*+)?~';

	private ConfiguredParser $parsers;

	public function __construct(?ConfiguredParser $parsers = null)
	{
		$this->parsers = $parsers ?? new ConfiguredParser();
	}

	/**
	 * @return array{list<FormSite>, list<FormRegion>}
	 */
	public function scan(string $latteSource): array
	{
		try {
			$tokens = $this->parsers->create()->parse($latteSource);
		} catch (CompileException | RegexpException | InvalidArgumentException $e) {
			return [[], []];
		}

		$collected = new FormFrames();

		/** @var list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames */
		$frames = [];

		// Full HTML element nesting (not just scope-opening elements): a </div> must be matched
		// against the right <div>, and frameBase records how tall the frame stack was before the
		// element's own n:attributes pushed onto it, so closing it truncates back to exactly that.
		/** @var list<array{tag: string, frameBase: int}> $elements */
		$elements = [];

		/** @var array{tag: string, frameBase: int}|null $opening */
		$opening = null;

		// The references this element's own n:attributes have produced so far. n:ifset may sit either
		// side of the n:name it guards, so a guard marks them retroactively as well as prospectively.
		/** @var list<array{int|string, int}> $elementRefs */
		$elementRefs = [];

		$depth = 0;

		foreach ($tokens as $index => $token) {
			if ($token->type === Token::HTML_TAG_BEGIN) {
				$opening = null;

				$tag = $this->elementName($token->name);

				if ($tag === '') {
					continue;
				}

				if ($token->closing) {
					$this->closeElement($tag, $elements, $frames);
				} else {
					$opening = ['tag' => $tag, 'frameBase' => count($frames)];
					$elementRefs = [];
				}
			} elseif ($token->type === Token::HTML_ATTRIBUTE_BEGIN) {
				if ($opening !== null) {
					$collected->noteArguments($token->value);
					$this->applyAttribute($token, $opening['tag'], $collected, $frames, $elementRefs);
				}
			} elseif ($token->type === Token::HTML_TAG_END) {
				if ($opening !== null) {
					if (strpos($token->text, '/') !== false || isset(self::VOID_ELEMENTS[$opening['tag']])) {
						$this->closeHtmlFrames($frames, $opening['frameBase']);
					} else {
						$elements[] = $opening;
					}

					$opening = null;
				}
			} elseif ($token->type === Token::MACRO_TAG) {
				if ($token->closing) {
					if ($depth > 0 && MacroPairing::closesBody($token)) {
						$depth--;
					}

					while (
						$frames !== []
						&& $frames[count($frames) - 1]['closer'] === self::CLOSER_MACRO
						&& $frames[count($frames) - 1]['depth'] > $depth
					) {
						array_pop($frames);
					}

					continue;
				}

				$opensBody = MacroPairing::opensBody($tokens, (int) $index);
				$collected->noteArguments($token->value);
				$this->applyMacro($token, $opensBody, $depth, $collected, $frames);

				if ($opensBody) {
					$depth++;
				}
			}
		}

		return [$collected->sites(), $collected->regions()];
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 * @param list<array{int|string, int}> $elementRefs
	 */
	private function applyAttribute(
		Token $token,
		string $tag,
		FormFrames $collected,
		array &$frames,
		array &$elementRefs
	): void
	{
		if ($token->name === self::ATTRIBUTE_IFSET) {
			$this->openGuard($token->value, self::CLOSER_HTML, 0, $collected, $frames, $elementRefs);

			return;
		}

		$checked = $token->name === self::ATTRIBUTE_IF ? ExistenceGuard::checkedBy($token->value) : null;
		if ($checked !== null) {
			$frames[] = self::check(FormFrames::FRAME_CHECK, $checked, self::CLOSER_HTML, 0, $collected);

			return;
		}

		$block = MacroPairing::BLOCK_ATTRIBUTES[$token->name] ?? null;
		if ($block !== null) {
			$this->openBlock($block, $token->value, $token->line, self::CLOSER_HTML, 0, $collected, $frames);

			return;
		}

		if ($token->name === self::ATTRIBUTE_NAME) {
			// FormMacros::macroNameAttr() opens a scope on a <form>, compared case-insensitively, and looks a control up
			// on any other tag.
			if ($tag === self::HTML_TAG_FORM) {
				$this->openForm(
					$this->firstLiteral($token->value),
					$token->line,
					self::CLOSER_HTML,
					0,
					$collected,
					$frames,
				);
			} else {
				$this->recordElementRef($elementRefs, $collected->addReference(
					ControlReference::KIND_NAME_ATTR,
					$this->firstWord($token->value),
					$token->line,
					$frames,
					$tag === self::HTML_TAG_LABEL,
				));
			}
		} elseif ($token->name === self::ATTRIBUTE_LABEL) {
			$this->recordElementRef($elementRefs, $collected->addReference(
				ControlReference::KIND_LABEL,
				$this->firstWord($token->value),
				$token->line,
				$frames,
			));
		} elseif ($token->name === self::ATTRIBUTE_FORM_CONTAINER) {
			$container = $this->singlePattern($token->value);
			$this->recordElementRef($elementRefs, $collected->addReference(
				ControlReference::KIND_CONTAINER,
				$container,
				$token->line,
				$frames,
			));
			$frames[] = [
				'kind' => FormFrames::FRAME_CONTAINER,
				'closer' => self::CLOSER_HTML,
				'depth' => 0,
				'siteIndex' => 0,
				'container' => $container,
				'line' => $token->line,
				'guard' => null,
			];
		}
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 */
	private function applyMacro(
		Token $token,
		bool $opensBody,
		int $depth,
		FormFrames $collected,
		array &$frames
	): void
	{
		// {formContext X} pushes $this->global->uiControl[X] exactly like {form X}, only without
		// rendering the tag - ignoring it would attribute its body's references to the enclosing form.
		if ($token->name === self::MACRO_FORM || $token->name === self::MACRO_FORM_CONTEXT) {
			$this->openForm(
				$this->singleWord($token->value),
				$token->line,
				self::CLOSER_MACRO,
				$depth + 1,
				$collected,
				$frames,
				$opensBody,
			);
		} elseif ($token->name === self::MACRO_BLOCK || $token->name === self::MACRO_DEFINE) {
			if ($opensBody) {
				$args = $token->value . $token->modifiers;
				$this->openBlock(
					$token->name,
					$args,
					$token->line,
					self::CLOSER_MACRO,
					$depth + 1,
					$collected,
					$frames,
				);
			}
		} elseif (FormOutlet::isInclude($token->name)) {
			$collected->addInclude($token->line, $frames);
		} elseif ($token->name === self::MACRO_IFSET) {
			if ($opensBody) {
				$this->openGuard($token->value, self::CLOSER_MACRO, $depth + 1, $collected, $frames, []);
			}
		} elseif ($token->name === self::MACRO_IF) {
			$checked = $opensBody ? ExistenceGuard::checkedBy($token->value) : null;
			if ($checked !== null) {
				$frames[] = self::check(
					FormFrames::FRAME_CHECK,
					$checked,
					self::CLOSER_MACRO,
					$depth + 1,
					$collected,
				);
			}
		} elseif (in_array($token->name, self::MACROS_ELSE, true)) {
			$last = array_key_last($frames);
			if (
				$last !== null
				&& in_array($frames[$last]['kind'], [FormFrames::FRAME_GUARD, FormFrames::FRAME_CHECK], true)
				&& $frames[$last]['closer'] === self::CLOSER_MACRO
				&& $frames[$last]['depth'] === $depth
			) {
				$frames[$last]['container'] = null;
			}
		} elseif ($token->name === self::MACRO_FORM_CONTAINER) {
			$container = $this->singlePattern($token->value);
			$collected->addReference(ControlReference::KIND_CONTAINER, $container, $token->line, $frames);

			if ($opensBody) {
				$frames[] = [
					'kind' => FormFrames::FRAME_CONTAINER,
					'closer' => self::CLOSER_MACRO,
					'depth' => $depth + 1,
					'siteIndex' => 0,
					'container' => $container,
					'line' => $token->line,
					'guard' => null,
				];
			}
		} elseif ($token->name === self::MACRO_INPUT) {
			$collected->addReference(
				ControlReference::KIND_INPUT,
				$this->firstWord($token->value),
				$token->line,
				$frames,
			);
		} elseif ($token->name === self::MACRO_INPUT_ERROR) {
			// An argument-less {inputError} names no control; with an argument, ':' is no part separator.
			if (trim($token->value) !== '') {
				$collected->addReference(
					ControlReference::KIND_INPUT_ERROR,
					$this->singlePattern($token->value),
					$token->line,
					$frames,
				);
			}
		} elseif ($token->name === self::MACRO_LABEL) {
			$collected->addReference(
				ControlReference::KIND_LABEL,
				$this->firstWord($token->value),
				$token->line,
				$frames,
			);
		}
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 */
	private function openForm(
		?string $name,
		int $line,
		string $closer,
		int $depth,
		FormFrames $collected,
		array &$frames,
		bool $opensBody = true
	): void
	{
		$site = $collected->openForm($name, $line);

		if (!$opensBody) {
			return;
		}

		$frames[] = [
			'kind' => FormFrames::FRAME_FORM,
			'closer' => $closer,
			'depth' => $depth,
			'siteIndex' => $site,
			'container' => null,
			'line' => $line,
			'guard' => null,
		];
	}

	/**
	 * @param list<array{int|string, int}> $elementRefs
	 * @param array{int|string, int}|null $location
	 */
	private function recordElementRef(array &$elementRefs, ?array $location): void
	{
		if ($location !== null) {
			$elementRefs[] = $location;
		}
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 * @param list<array{int|string, int}> $elementRefs
	 */
	private function openGuard(
		string $args,
		string $closer,
		int $depth,
		FormFrames $collected,
		array &$frames,
		array $elementRefs
	): void
	{
		if (!ExistenceGuard::isComponentCheck($args)) {
			return;
		}

		$frames[] = self::check(FormFrames::FRAME_GUARD, $args, $closer, $depth, $collected);

		// n:ifset guards its whole element, including the n:name Latte parsed before it.
		foreach ($elementRefs as $kept) {
			$collected->guard($kept, ExistenceGuard::pathOf($args));
		}
	}

	/**
	 * @param FormFrames::FRAME_GUARD|FormFrames::FRAME_CHECK $kind
	 * @return array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}
	 */
	private static function check(
		string $kind,
		string $checked,
		string $closer,
		int $depth,
		FormFrames $collected
	): array
	{
		return [
			'kind' => $kind,
			'closer' => $closer,
			'depth' => $depth,
			'siteIndex' => $collected->formVariable(),
			'container' => ExistenceGuard::receiverOf($checked),
			'line' => 0,
			'guard' => ExistenceGuard::pathOf($checked),
		];
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 */
	private function openBlock(
		string $macro,
		string $args,
		int $line,
		string $closer,
		int $depth,
		FormFrames $collected,
		array &$frames
	): void
	{
		$name = DeclarationScanner::blockName($args);
		$isLiteral = $name !== '' && !DeclarationScanner::isDynamicName($name);
		if ($macro === self::MACRO_BLOCK && !$isLiteral) {
			return;
		}

		$isDefine = $macro === self::MACRO_DEFINE;
		$name = $isLiteral ? $name : '';
		$collected->addBlock($isDefine ? FormOutlet::KIND_DEFINE : FormOutlet::KIND_BLOCK, $name, $line, $frames);
		$frames[] = [
			'kind' => $isDefine ? FormFrames::FRAME_DEFINE : FormFrames::FRAME_BLOCK,
			'closer' => $closer,
			'depth' => $depth,
			'siteIndex' => 0,
			'container' => $name,
			'line' => $line,
			'guard' => null,
		];
	}

	/**
	 * The lowercase element name of an HTML_TAG_BEGIN token, empty for <!--, <!DOCTYPE and <?, whose name is null
	 * despite the vendor's string type.
	 *
	 * @param mixed $name
	 */
	private function elementName($name): string
	{
		return is_string($name) ? strtolower($name) : '';
	}

	/**
	 * @param list<array{tag: string, frameBase: int}> $elements
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 */
	private function closeElement(string $tag, array &$elements, array &$frames): void
	{
		for ($i = count($elements) - 1; $i >= 0; $i--) {
			if ($elements[$i]['tag'] !== $tag) {
				continue;
			}

			$this->closeHtmlFrames($frames, $elements[$i]['frameBase']);
			array_splice($elements, $i);

			return;
		}
	}

	/**
	 * @param list<array{kind: FormFrames::FRAME_*, closer: string, depth: int, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> $frames
	 */
	private function closeHtmlFrames(array &$frames, int $frameBase): void
	{
		// Latte balances an element only against its own n:attributes: {form}/{formContainer} bodies
		// may legally start inside an element and end after it, so an element close must remove the
		// frames its n:attributes opened and leave macro-closed frames to their own closing tag.
		for ($i = count($frames) - 1; $i >= $frameBase; $i--) {
			if ($frames[$i]['closer'] === self::CLOSER_HTML) {
				array_splice($frames, $i, 1);
			}
		}
	}

	/** The component name pattern of {input}/{label}/n:name, the first ':'-separated word; the rest names a part. */
	private function firstWord(string $args): ?string
	{
		$word = (new MacroTokens($args))->fetchWord();

		return self::namePattern($word === null ? null : explode(':', $word)[0]);
	}

	private function firstLiteral(string $args): ?string
	{
		$word = (new MacroTokens($args))->fetchWord();

		return ComponentNameSyntax::literalName($word === null ? null : explode(':', $word)[0]);
	}

	/** The literal name of {form}/{formContext}/{formContainer}/n:formContainer, a single word with no ':' parts. */
	private function singleWord(string $args): ?string
	{
		return ComponentNameSyntax::literalName((new MacroTokens($args))->fetchWord());
	}

	private function singlePattern(string $args): ?string
	{
		return self::namePattern((new MacroTokens($args))->fetchWord());
	}

	/**
	 * A macro word as a name pattern: a word starting with '$' is a value (a name or a component object), a
	 * single-quoted word a literal, any other word (in double quotes or bare) a PHP string with interpolation.
	 */
	private static function namePattern(?string $word): ?string
	{
		$word = trim((string) $word);
		if ($word === '' || $word[0] === "'") {
			return ComponentNameSyntax::literalName($word === '' ? null : $word);
		}

		if ($word[0] === '$') {
			return ComponentNameSyntax::DYNAMIC_SEGMENT;
		}

		$word = ComponentNameSyntax::dequote($word);
		$pieces = preg_split(self::INTERPOLATION_PATTERN, $word);
		if ($pieces === false || count($pieces) === 1) {
			return ComponentNameSyntax::literalName($word);
		}

		$parts = [];
		foreach ($pieces as $index => $piece) {
			if ($index > 0) {
				$parts[] = [false, ''];
			}

			$parts[] = [true, $piece];
		}

		return ComponentNameSyntax::interpolatedPattern($parts);
	}

}
