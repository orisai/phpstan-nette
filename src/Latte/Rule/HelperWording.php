<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Postprocess\FilterRewriter;
use OriPhpstan\Nette\Latte\Postprocess\FormTagMarker;
use OriPhpstan\Nette\Latte\Postprocess\LineMapper;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Rules\IdentifierRuleError;
use function array_column;
use function in_array;
use function is_string;
use function max;
use function preg_match;
use function preg_replace_callback;
use function sprintf;
use function strlen;
use function strncmp;
use function strpos;
use function substr;
use function ucfirst;

/**
 * Words the findings on a call of the compiled template by the tag, filter or function it is compiled from instead of
 * the helper of the runtime it calls.
 */
final class HelperWording
{

	private const LATTE_HELPERS = 'Latte\\\\(?:Runtime|Essential)\\\\(?:Filters|HtmlHelpers|XmlHelpers|Helpers|Nodes\\\\NAttrNode|Template)';

	/** The helper of this library => the tags compiled to it, the first being named where the line has none of them. */
	private const TAGS = [
		'form' => ['form', 'formContext'],
		'formObject' => ['form', 'formContext'],
		'formContainer' => ['formContainer'],
		'formField' => ['input', 'label', 'inputError'],
		'formFieldPart' => ['input', 'label'],
		'formInput' => ['input'],
		'formLabel' => ['label'],
		'component' => ['control'],
		'uiLink' => ['link'],
		'uiPresenterLink' => ['plink'],
		'uiIsLinkCurrent' => ['ifCurrent'],
		'uiIsLinkCurrentNamed' => ['ifCurrent'],
		'snippetId' => ['snippet', 'snippetArea'],
		'embedTemplate' => ['embed'],
		'layoutName' => ['extends', 'layout'],
		'translate' => ['_', 'translate'],
		'classes' => [],
	];

	/** The helper of this library => the attribute compiled to it, named where the line has none of its tags. */
	private const ATTRIBUTES = [
		'form' => 'n:name',
		'formObject' => 'n:name',
		'formContainer' => 'n:formContainer',
		'formField' => 'n:name',
		'formFieldPart' => 'n:name',
		'formLabel' => 'n:label',
		'uiLink' => 'n:href',
		'uiIsLinkCurrent' => 'n:ifCurrent',
		'snippetId' => 'n:snippet',
		'classes' => 'n:class',
	];

	/** The helper of this library or of Latte => the written value it takes, which no tag names. */
	private const VALUES = [
		'htmlBoolAttribute' => 'the attribute',
		'htmlListAttribute' => 'the attribute',
		'htmlStyleAttribute' => 'the attribute',
		'htmlDataAttribute' => 'the attribute',
		'htmlJsonAttribute' => 'the attribute',
		'htmlAriaAttribute' => 'the attribute',
		'validateTagChange' => 'n:tag',
		'checkTagSwitch' => 'n:tag',
		'attrs' => 'n:attr',
		'htmlAttributes' => 'n:attr',
		'convertTo' => 'the filtered content',
		'safeUrl' => '|checkUrl',
	];

	/** The method of the template => the tags compiled to its call, named only where the line has one of them. */
	private const TEMPLATE_METHODS = [
		'renderBlock' => ['include', 'includeblock'],
		'hasBlock' => ['ifset', 'elseifset'],
	];

	private Node $node;

	/** @var array<int, list<array{name: string, column: int}>> */
	private array $lineMacros;

	/**
	 * @param Node $node the call the findings are on
	 * @param array<int, list<array{name: string, column: int}>> $lineMacros the tags of each line of the template
	 */
	public function __construct(Node $node, array $lineMacros)
	{
		$this->node = $node;
		$this->lineMacros = $lineMacros;
	}

	/**
	 * Whether the text names a helper the compiled code calls.
	 */
	public static function concerns(string $text): bool
	{
		return strpos($text, Helpers::class . '::') !== false
			|| preg_match('~\b' . self::LATTE_HELPERS . '::~', $text) === 1;
	}

	/**
	 * Whether a finding is about how the compiled code calls Latte, which the template cannot change.
	 */
	public static function isOfCompiledCode(IdentifierRuleError $error, Node $node): bool
	{
		$identifier = $error->getIdentifier();
		if (strncmp($identifier, 'orisai.', 7) === 0) {
			return false;
		}

		$message = $error->getMessage();
		if (strpos($message, 'Nette\Bridges\CacheLatte\CacheMacro::') !== false) {
			return true;
		}

		if (substr($identifier, -strlen('.internalClass')) !== '.internalClass') {
			return false;
		}

		return $node->hasAttribute(LineMapper::WRITTEN_ATTRIBUTE)
			|| strpos($message, 'Latte\Essential\CachingIterator') !== false
			|| (strpos($message, 'Latte\Essential\Filters') !== false && self::callableOf($node) !== null);
	}

	public function reword(string $text): string
	{
		$reworded = (string) preg_replace_callback(
			'~(?:\b(?:static )?method )?\b(' . self::helpersPattern() . ')::(\w+)\(\)~i',
			function (array $match): string {
				$title = $this->titleOf($match[1], $match[2]);

				return $title ?? $match[0];
			},
			$text,
		);
		if ($reworded === $text) {
			return $text;
		}

		$reworded = $this->countedAsWritten($reworded);

		return preg_match('~^(?:function|the) ~', $reworded) === 1 ? ucfirst($reworded) : $reworded;
	}

	private static function helpersPattern(): string
	{
		return 'OriPhpstan\\\\Nette\\\\Latte\\\\Runtime\\\\Helpers|' . self::LATTE_HELPERS;
	}

	private function titleOf(string $class, string $method): ?string
	{
		if ($class === 'Latte\Runtime\Template') {
			return $this->titleOfTemplateMethod($method);
		}

		$callable = self::callableOf($this->node);
		if ($callable !== null) {
			return $callable;
		}

		if (isset(self::VALUES[$method])) {
			return self::VALUES[$method];
		}

		return $class === Helpers::class ? $this->titleOfTag($method) : null;
	}

	private static function callableOf(Node $node): ?string
	{
		$filter = $node->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE);
		if (is_string($filter)) {
			return '|' . $filter;
		}

		$function = $node->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE);

		return is_string($function) ? 'function ' . $function : null;
	}

	private function titleOfTag(string $method): ?string
	{
		$tag = $this->node->getAttribute(FormTagMarker::TAG_ATTRIBUTE);
		if ($tag === FormTagMarker::N_NAME) {
			return 'n:name';
		}

		if (is_string($tag)) {
			// Latte 2 compiles a label without its line, so the whole template tells {label} from n:label.
			return $tag === 'label' && !$this->isInTemplate($tag) ? 'n:label' : '{' . $tag . '}';
		}

		foreach (self::TAGS[$method] ?? [] as $written) {
			if ($this->isOnLine($written)) {
				return '{' . $written . '}';
			}
		}

		if (isset(self::ATTRIBUTES[$method])) {
			return self::ATTRIBUTES[$method];
		}

		return isset(self::TAGS[$method][0]) ? '{' . self::TAGS[$method][0] . '}' : null;
	}

	private function titleOfTemplateMethod(string $method): ?string
	{
		$tags = self::TEMPLATE_METHODS[$method] ?? [];
		if ($method === 'createTemplate' && $this->node instanceof CallLike) {
			$type = $this->node->getRawArgs()[2] ?? null;
			$tags = $type instanceof Arg && $type->value instanceof String_ ? [$type->value->value] : [];
		}

		foreach ($tags as $tag) {
			if ($this->isOnLine($tag)) {
				return '{' . $tag . '}';
			}
		}

		return null;
	}

	private function isOnLine(string $tag): bool
	{
		return in_array($tag, array_column($this->lineMacros[$this->node->getStartLine()] ?? [], 'name'), true);
	}

	private function isInTemplate(string $tag): bool
	{
		foreach ($this->lineMacros as $macros) {
			if (in_array($tag, array_column($macros, 'name'), true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The numbers of a finding on a call with the arguments the compiled code passes before those of the template left
	 * out: the filtered value is the first argument.
	 */
	private function countedAsWritten(string $text): string
	{
		$added = $this->addedArguments();
		if ($added === 0) {
			return $text;
		}

		$written = static fn (string $number): string => (string) max(0, (int) $number - $added);
		$text = (string) preg_replace_callback(
			'~\b(Parameter|parameter) #(\d+)(?= (?:\.{3})?\$)~',
			static fn (array $match): string => $match[1] . ' #' . $written($match[2]),
			$text,
		);

		return (string) preg_replace_callback(
			'~ invoked with (\d+) parameters?, (?:(at least )?(\d+)(?:-(\d+))?) required\.$~',
			static function (array $match) use ($written): string {
				$passed = $written($match[1]);

				return sprintf(
					' invoked with %s parameter%s, %s%s%s required.',
					$passed,
					$passed === '1' ? '' : 's',
					$match[2],
					$written($match[3]),
					isset($match[4]) ? '-' . $written($match[4]) : '',
				);
			},
			$text,
		);
	}

	/**
	 * How many arguments the compiled code passes before those of the template: the content type, and to a conversion of
	 * the filtered content the type it converts to.
	 */
	private function addedArguments(): int
	{
		$first = $this->node instanceof CallLike ? $this->node->getRawArgs()[0] ?? null : null;
		if (
			!$first instanceof Arg
			|| !$first->value instanceof StaticCall
			|| !$first->value->class instanceof Name
			|| $first->value->class->toString() !== Helpers::class
			|| !$first->value->name instanceof Identifier
			|| $first->value->name->toString() !== 'filterInfo'
		) {
			return 0;
		}

		return self::callableOf($this->node) === null ? 2 : 1;
	}

}
