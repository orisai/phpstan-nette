<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Postprocess\WrittenBlockTags;
use OriPhpstan\Nette\Latte\Throws\TemplateThrows;
use PHPStan\Reflection\ClassReflection;
use function array_key_exists;
use function count;
use function in_array;
use function is_string;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;
use function trim;
use function ucfirst;

/**
 * Words the findings of a compiled template by what its author wrote: the file, its blocks, snippets and variables
 * instead of the compiled class and its members.
 */
final class TemplateWording
{

	private const COMPILED_CLASS = '\\\\?\bLatte(?:Tpl|Edge)_\w+';

	private const DECLARED_VARIABLE = '\$prop_\d+_(\w+)';

	/** The class whose members a template calls through `$this`. */
	private const TEMPLATE_CLASS = 'Latte\Runtime\Template';

	/** Latte forbids templates to write a variable of this prefix. */
	private const COMPILER_VARIABLE = '$ʟ_';

	/** The findings about the values assigned to a declared variable, of which the compiled property gets one only. */
	private const PROPERTY_USAGE = ['property.onlyRead', 'property.tooWideBool', 'property.unusedType'];

	/** The finding of a `{try}` around what PHPStan knows no exception of. */
	private const DEAD_TRY = 'catch.neverThrown';

	/** What PHPStan's finding of a checked exception advises, which CheckedExceptionRule reports in a template. */
	private const THROWS_TAG = 'PHPDoc @throws tag';

	/** @var array<string, string> lowercase method => what it is compiled from */
	private array $methods;

	/**
	 * @param array<string, string> $methods
	 */
	private function __construct(array $methods)
	{
		$this->methods = $methods;
	}

	/**
	 * @param ClassReflection|null $class the compiled class
	 */
	public static function of(?ClassReflection $class): self
	{
		$methods = ['lattemain' => 'the file', 'latteprepare' => 'the file'];
		if ($class === null) {
			return new self($methods);
		}

		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$comment = $method->getDocComment();
			$title = is_string($comment) ? self::titleOfTag($comment) : null;
			if ($title !== null) {
				$methods[strtolower($method->getName())] = $title;
			}
		}

		foreach (WrittenBlockTags::CONSTANTS as $name) {
			if (!$class->hasConstant($name)) {
				continue;
			}

			foreach ($class->getConstant($name)->getValueType()->getConstantArrays() as $layers) {
				foreach ($layers->getKeyTypes() as $i => $layer) {
					$kind = $layer->getValue() === 'snippet' ? 'snippet' : 'block';
					foreach ($layers->getValueTypes()[$i]->getConstantArrays() as $blocks) {
						foreach ($blocks->getKeyTypes() as $j => $block) {
							$info = $blocks->getValueTypes()[$j];
							$strings = $info->getConstantStrings();
							if ($strings === []) {
								$strings = $info->getFirstIterableValueType()->getConstantStrings();
							}

							if (count($strings) === 1) {
								$methods[strtolower($strings[0]->getValue())] = trim($kind . ' ' . $block->getValue());
							}
						}
					}
				}
			}
		}

		return new self($methods);
	}

	/**
	 * Whether the text names the compiled code.
	 */
	public static function concerns(string $text): bool
	{
		return strpos($text, self::COMPILER_VARIABLE) !== false
			|| preg_match('~' . self::COMPILED_CLASS . '~', $text) === 1;
	}

	/**
	 * Whether a finding is about the compiled code only, which the template cannot change.
	 */
	public static function isOfCompiledCode(string $identifier, string $message): bool
	{
		if (strncmp($identifier, 'orisai.', 7) === 0) {
			return false;
		}

		return strpos($message, self::COMPILER_VARIABLE) !== false
			|| $identifier === self::DEAD_TRY
			|| ($identifier === TemplateThrows::IDENTIFIER && strpos($message, self::THROWS_TAG) !== false)
			|| (
				in_array($identifier, self::PROPERTY_USAGE, true)
				&& preg_match('~' . self::COMPILED_CLASS . '::' . self::DECLARED_VARIABLE . '~', $message) === 1
			);
	}

	public function reword(string $text): string
	{
		$reworded = (string) preg_replace_callback(
			'~(?:\b(?:static )?(?:method|property) )?' . self::COMPILED_CLASS . '::(?:(\w+)\(\)|' . self::DECLARED_VARIABLE . ')~i',
			function (array $match): string {
				if (isset($match[2])) {
					return 'variable $' . $match[2];
				}

				$method = strtolower($match[1]);

				return array_key_exists($method, $this->methods) ? $this->methods[$method] : $match[0];
			},
			$text,
		);
		$reworded = (string) preg_replace_callback(
			'~\bclass ' . self::COMPILED_CLASS . '~i',
			static fn (): string => 'the template',
			$reworded,
		);
		$reworded = (string) preg_replace_callback(
			'~' . self::COMPILED_CLASS . '~',
			static fn (): string => self::TEMPLATE_CLASS,
			$reworded,
		);
		// The position counts the parameters the compiled method gets for the variables of the template.
		$reworded = (string) preg_replace(
			'~\bParameter #\d+ (?=\$\w+ of (?:the file|block|snippet)\b)~',
			'Parameter ',
			$reworded,
		);
		if (strncmp($reworded, $text, 1) === 0) {
			return $reworded;
		}

		return ucfirst(strncmp($reworded, 'the ', 4) === 0 ? substr($reworded, 4) : $reworded);
	}

	/**
	 * What the comment of a method says its block was written as: `{block $name}` or `n:block="$name"`.
	 */
	private static function titleOfTag(string $comment): ?string
	{
		if (preg_match('~^/\*\*\s+\* (?:\{(\w+)\s*(.*)\}|n:(?:\w+-)?(\w+)="(.*)")$~m', $comment, $match) !== 1) {
			return null;
		}

		$name = trim($match[4] ?? $match[2]);
		if (preg_match('~^(?:local\s+)?((?:"(?:[^"\\\\]|\\\\.)*"|[^,|"])+)~', $name, $written) === 1) {
			$name = trim($written[1]);
		}

		return trim((strncmp($match[3] ?? $match[1], 'snippet', 7) === 0 ? 'snippet ' : 'block ') . $name);
	}

}
