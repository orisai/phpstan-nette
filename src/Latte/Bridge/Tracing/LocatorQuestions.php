<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Scalar\Encapsed;
use PhpParser\Node\Scalar\EncapsedStringPart;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use Throwable;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;

/**
 * Asks a template locator about a call once per combination of the constant strings its arguments may be, and joins
 * the answers into one render's file alternatives.
 */
final class LocatorQuestions
{

	private const MAX_COMBINATIONS = 16;

	private AssignedValueTyper $typer;

	private ReflectionProvider $reflectionProvider;

	private FileReplacement $replacement;

	public function __construct(
		AssignedValueTyper $typer,
		ReflectionProvider $reflectionProvider,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->typer = $typer;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param list<Arg> $arguments
	 * @param list<string> $readSet
	 * @return array{LocatedTemplates|null, list<string>, list<string>, string|null} the joined answer, null when a
	 *         combination is not located; the files and the directory listings the locator declared; the message of
	 *         the locator's exception
	 */
	public function ask(
		TemplateLocator $locator,
		string $method,
		Frame $frame,
		array $arguments,
		array &$readSet
	): array
	{
		$choices = [];
		foreach ($arguments as $argument) {
			$choices[] = $this->strings($argument->value, $frame, $readSet);
		}

		$combinations = self::combinations($choices);
		$singles = [self::singles($choices)];
		[$answers, $files, $listings, $error] = $this->answers(
			$locator,
			$method,
			$frame,
			$arguments,
			$combinations ?? $singles,
		);
		$joined = $answers === null ? null : self::joined($answers);
		if ($answers !== null && $joined === null) {
			[$answers, $files, $listings, $error] = $this->answers($locator, $method, $frame, $arguments, $singles);
			$joined = $answers === null ? null : $answers[0];
		}

		return [$joined, array_values(array_unique($files)), array_values(array_unique($listings)), $error];
	}

	/**
	 * @param list<Arg> $arguments
	 * @param list<list<string|null>> $combinations
	 * @return array{list<LocatedTemplates>|null, list<string>, list<string>, string|null}
	 */
	private function answers(
		TemplateLocator $locator,
		string $method,
		Frame $frame,
		array $arguments,
		array $combinations
	): array
	{
		$files = [];
		$listings = [];
		$answers = [];
		foreach ($combinations as $strings) {
			$question = new LocatorCall(
				$method,
				$this->replacement->toProject($frame->getFile()),
				$arguments,
				$strings,
				$this->reflectionProvider,
			);
			$error = null;
			try {
				$answer = $locator->locate($question);
			} catch (Throwable $e) {
				$answer = null;
				$error = $e->getMessage();
			}

			$files = array_merge($files, $question->getFileInputs());
			$listings = array_merge($listings, $question->getListingInputs());
			if ($answer === null) {
				return [null, $files, $listings, $error];
			}

			$answers[] = $answer;
		}

		return [$answers, $files, $listings, null];
	}

	/**
	 * @param list<string> $readSet
	 * @return list<string> the constant strings the expression may be, none when it may be another value
	 */
	public function strings(Expr $expr, Frame $frame, array &$readSet): array
	{
		if ($expr instanceof String_) {
			return [$expr->value];
		}

		if ($expr instanceof Dir) {
			$directory = $this->replacement->directoryOf($frame->getFile());

			return $directory === null ? [] : [$directory];
		}

		if ($expr instanceof Concat) {
			return self::product([
				$this->strings($expr->left, $frame, $readSet),
				$this->strings($expr->right, $frame, $readSet),
			]);
		}

		if ($expr instanceof Encapsed) {
			$parts = [];
			foreach ($expr->parts as $part) {
				$parts[] = $part instanceof EncapsedStringPart
					? [$part->value]
					: $this->strings($part, $frame, $readSet);
			}

			return self::product($parts);
		}

		if ($expr instanceof Ternary && $expr->if !== null) {
			return self::unionOf([
				$this->strings($expr->if, $frame, $readSet),
				$this->strings($expr->else, $frame, $readSet),
			]);
		}

		$type = $this->typer->typeOf($expr, $frame, $readSet);
		if (!$type->isString()->yes() || !$type->isConstantScalarValue()->yes()) {
			return [];
		}

		$strings = [];
		foreach ($type->getConstantStrings() as $constant) {
			$strings[] = $constant->getValue();
		}

		return $strings;
	}

	/**
	 * @param list<list<string>> $alternatives
	 * @return list<string>
	 */
	private static function unionOf(array $alternatives): array
	{
		$union = [];
		foreach ($alternatives as $strings) {
			if ($strings === []) {
				return [];
			}

			foreach ($strings as $string) {
				$union[$string] = true;
			}
		}

		return array_map('strval', array_keys($union));
	}

	/**
	 * @param list<list<string>> $parts
	 * @return list<string> the strings the parts concatenate to, none past the limit
	 */
	private static function product(array $parts): array
	{
		$strings = [''];
		foreach ($parts as $part) {
			$next = [];
			foreach ($strings as $prefix) {
				foreach ($part as $string) {
					$next[$prefix . $string] = true;
				}
			}

			if ($next === [] || count($next) > self::MAX_COMBINATIONS) {
				return [];
			}

			$strings = array_map('strval', array_keys($next));
		}

		return $strings;
	}

	/**
	 * @param list<list<string>> $choices
	 * @return list<list<string|null>>|null null past the limit
	 */
	private static function combinations(array $choices): ?array
	{
		$combinations = [[]];
		foreach ($choices as $strings) {
			$next = [];
			foreach ($combinations as $combination) {
				foreach ($strings === [] ? [null] : $strings as $string) {
					$next[] = array_merge($combination, [$string]);
				}
			}

			if (count($next) > self::MAX_COMBINATIONS) {
				return null;
			}

			$combinations = $next;
		}

		return $combinations;
	}

	/**
	 * @param list<list<string>> $choices
	 * @return list<string|null>
	 */
	private static function singles(array $choices): array
	{
		$strings = [];
		foreach ($choices as $choice) {
			$strings[] = count($choice) === 1 ? $choice[0] : null;
		}

		return $strings;
	}

	/**
	 * @param list<LocatedTemplates> $answers
	 */
	private static function joined(array $answers): ?LocatedTemplates
	{
		$first = $answers[0];
		$files = [];
		foreach ($answers as $answer) {
			if (
				$answer->getParametersArgument() !== $first->getParametersArgument()
				|| $answer->hasFactoryDefaults() !== $first->hasFactoryDefaults()
				|| $answer->getParametersCalls() !== $first->getParametersCalls()
				|| !self::sameVariables($answer->getAddedVariables(), $first->getAddedVariables())
			) {
				return null;
			}

			$files = array_merge($files, $answer->getFiles());
		}

		return count($answers) === 1
			? $first
			: new LocatedTemplates(
				array_values(array_unique($files)),
				$first->getParametersArgument(),
				$first->hasFactoryDefaults(),
				$first->getAddedVariables(),
				$first->getParametersCalls(),
			);
	}

	/**
	 * @param array<string, Type> $a
	 * @param array<string, Type> $b
	 */
	private static function sameVariables(array $a, array $b): bool
	{
		if (array_keys($a) !== array_keys($b)) {
			return false;
		}

		foreach ($a as $name => $type) {
			if (!$type->equals($b[$name])) {
				return false;
			}
		}

		return true;
	}

}
