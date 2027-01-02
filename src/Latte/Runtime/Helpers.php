<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Runtime;

use Latte\Runtime\FilterInfo;
use Latte\Runtime\Html;
use LogicException;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Nette\Utils\DateTime;
use Nette\Utils\Html as NetteHtml;
use stdClass;
use Stringable;

/** @codeCoverageIgnore analysis-only stand-ins the compiled templates call, never executed */
final class Helpers
{

	/** Node attribute of the call a `{form scope x}` is compiled to, which may read a container of the open form. */
	public const FORM_SCOPE_ATTRIBUTE = 'latte.formScope';

	/** Node attribute of component(): the method `{control}` renders it by, none where its name is computed. */
	public const RENDER_METHOD_ATTRIBUTE = 'latte.renderMethod';

	private function __construct()
	{
	}

	/**
	 * @return Html|string
	 */
	public static function capturedString()
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $name
	 */
	public static function snippetId($name): string
	{
		return '';
	}

	/**
	 * @param object|string $name
	 */
	public static function component($name): void
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param array<mixed>|null $args
	 */
	public static function startCache(?array $args = null): bool
	{
		throw new LogicException('never executed');
	}

	public static function endCache(): void
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string $destination
	 * @param array<mixed> $args
	 */
	public static function uiLink($destination, array $args = []): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string $destination
	 * @param array<mixed> $args
	 */
	public static function uiPresenterLink($destination, array $args = []): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $destination
	 * @param mixed ...$args
	 */
	public static function uiIsLinkCurrent($destination, ...$args): bool
	{
		throw new LogicException('never executed');
	}

	/**
	 * `{ifCurrent}` with named arguments (Latte 3.0), which isLinkCurrent() refuses unless it declares them.
	 *
	 * @param list<string> $names
	 * @param mixed $destination
	 * @param mixed ...$args
	 */
	public static function uiIsLinkCurrentNamed(array $names, $destination, ...$args): bool
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $args
	 */
	public static function presenterIsLinkCurrent(?string $destination = null, $args = []): bool
	{
		throw new LogicException('never executed');
	}

	public static function presenterIsModuleCurrent(string $module): bool
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $target
	 */
	public static function embedTemplate($target): void
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|false|null $name
	 */
	public static function layoutName($name): void
	{
		throw new LogicException('never executed');
	}

	public static function form(string $name): UiForm
	{
		throw new LogicException('never executed');
	}

	public static function formObject(Form $form): UiForm
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|int|object $name
	 */
	public static function formContainer($name): Container
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|int|object $name
	 */
	public static function formField($name): BaseControl
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|int|object $name
	 * @return BaseControl&PartAddressableControl
	 */
	public static function formFieldPart($name): BaseControl
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|int|object $name
	 */
	public static function formLabel($name): NetteHtml
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param string|int|object $name
	 * @param mixed $part
	 */
	public static function formInput($name, $part = null): NetteHtml
	{
		throw new LogicException('never executed');
	}

	/**
	 * @template T
	 * @param T ...$values
	 * @return T
	 */
	public static function oneOf(...$values)
	{
		throw new LogicException('never executed');
	}

	public static function filterInfo(): FilterInfo
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $message
	 * @param mixed ...$parameters
	 */
	public static function translate($message, ...$parameters): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $time
	 * @param mixed $delta
	 */
	public static function modifyDate($time, $delta, ?string $unit = null): ?DateTime
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param Stringable|string|null $link
	 */
	public static function absoluteUrl($link): ?string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @template TValue of array<mixed>|string
	 * @param TValue $value
	 * @return (TValue is array ? array<key-of<TValue>, value-of<TValue>> : string)
	 */
	public static function slice($value, int $start, ?int $length = null, bool $preserveKeys = false)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @template TValue of iterable<mixed>|string
	 * @param TValue $value
	 * @return (TValue is string ? string : (TValue is array ? array<key-of<TValue>, value-of<TValue>> : iterable<mixed>))
	 */
	public static function limit($value, int $length)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $value
	 */
	public static function htmlBoolAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param array<mixed>|string|int|float|Stringable|null $value
	 */
	public static function htmlListAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param array<mixed>|string|int|float|Stringable|null $value
	 */
	public static function htmlStyleAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param bool|array<mixed>|stdClass|string|int|float|Stringable|null $value
	 */
	public static function htmlDataAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $value
	 */
	public static function htmlJsonAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param bool|array<mixed>|string|int|float|Stringable|null $value
	 */
	public static function htmlAriaAttribute($value): string
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed $value
	 */
	public static function isChanged($value): bool
	{
		throw new LogicException('never executed');
	}

	public static function hasBlock(string $name): bool
	{
		throw new LogicException('never executed');
	}

	public static function hasTemplate(string $name): bool
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed ...$args
	 * @return mixed
	 */
	public static function unknownFilter(...$args)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed ...$args
	 * @return mixed
	 */
	public static function untypedFilter(...$args)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed ...$args
	 * @return mixed
	 */
	public static function untypedFunction(...$args)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @template T of object
	 * @param class-string<T> $class
	 * @return T
	 */
	public static function templateTypeInstance(string $class)
	{
		throw new LogicException('never executed');
	}

	/**
	 * @param mixed ...$args
	 */
	public static function analyzed(...$args): void
	{
	}

	/**
	 * The variables a block rendered here is handed.
	 *
	 * @param mixed ...$variables
	 */
	public static function handed(...$variables): void
	{
	}

	/**
	 * What Latte binds a block parameter to: `$ʟ_args[position] ?? $ʟ_args['name']`.
	 *
	 * @param array<mixed> $args
	 * @return mixed
	 */
	public static function blockArgument(array $args, ?int $position, string $name)
	{
		return ($position !== null ? $args[$position] ?? null : null) ?? $args[$name] ?? null;
	}

	public static function edgeScope(string $edge): void
	{
	}

	/**
	 * @param array<int|string, string|bool|null> $classes
	 */
	public static function classes(array $classes): string
	{
		throw new LogicException('never executed');
	}

}
