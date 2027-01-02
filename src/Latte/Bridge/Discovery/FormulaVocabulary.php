<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use LogicException;
use Nette\Application\Helpers;
use function basename;
use function dirname;
use function in_array;
use function lcfirst;
use function preg_match;
use function sort;
use function strlen;
use function strncmp;
use function strpbrk;
use function substr;
use function substr_compare;
use const DIRECTORY_SEPARATOR;
use const SORT_STRING;

/**
 * The template paths of every known discovery formula, mirrored from its origin, with the runtime-only inputs at their
 * static defaults (the resolved view, the default layout, the name property at its declared default).
 */
final class FormulaVocabulary
{

	public const VENDOR_TWO_CANDIDATE = 'vendor-two-candidate';

	public const SAMEDIR_SINGLE = 'samedir-single';

	public const SAMEDIR_SINGLE_LCFIRST = 'samedir-single-lcfirst';

	public const DIRNAME_LCFIRST = 'dirname-lcfirst';

	public const DIRNAME_TEMPLATES_LCFIRST = 'dirname-templates-lcfirst';

	public const DIRNAME_TEMPLATES_LCFIRST_FALLBACK = 'dirname-templates-lcfirst-fallback';

	public const DIRNAME_PROPERTY_LCFIRST = 'dirname-property-lcfirst';

	public const VENDOR_LAYOUT_WALK = 'vendor-layout-walk';

	public const VIEW_FORMULAS = [
		self::VENDOR_TWO_CANDIDATE,
		self::SAMEDIR_SINGLE,
		self::SAMEDIR_SINGLE_LCFIRST,
	];

	public const CONVENTION_FORMULAS = [
		self::DIRNAME_LCFIRST,
		self::DIRNAME_TEMPLATES_LCFIRST,
		self::DIRNAME_TEMPLATES_LCFIRST_FALLBACK,
		self::DIRNAME_PROPERTY_LCFIRST,
	];

	public const NAME_PROPERTY_FORMULAS = [
		self::DIRNAME_LCFIRST,
		self::DIRNAME_PROPERTY_LCFIRST,
	];

	/** The action-name guard of Presenter::initGlobalParameters(): no request dispatches to a name outside it. */
	public const VIEW_NAME_PATTERN = '#^[a-zA-Z0-9][a-zA-Z0-9_\x7f-\xff]*$#D';

	public static function isKnown(string $formula): bool
	{
		return in_array($formula, self::VIEW_FORMULAS, true)
			|| in_array($formula, self::CONVENTION_FORMULAS, true)
			|| $formula === self::VENDOR_LAYOUT_WALK;
	}

	/**
	 * @param self::VENDOR_TWO_CANDIDATE|self::SAMEDIR_SINGLE|self::SAMEDIR_SINGLE_LCFIRST $formula
	 * @param callable(string): bool $isDir
	 * @param bool $sameDirectory whether a presenter whose directory and parent have no templates/ directory has its
	 *   templates beside it (nette/application 3.2.3+)
	 * @return list<string>
	 */
	public static function viewCandidates(
		string $formula,
		string $classFile,
		string $presenter,
		string $view,
		callable $isDir,
		bool $sameDirectory
	): array
	{
		if ($formula === self::VENDOR_TWO_CANDIDATE) {
			$dir = self::templatesBase($classFile, $isDir, $sameDirectory);
			if ($dir === null) {
				return [dirname($classFile) . "/$view.latte"];
			}

			return [
				"$dir/templates/$presenter/$view.latte",
				"$dir/templates/$presenter.$view.latte",
			];
		}

		$dir = dirname($classFile);
		$view = $formula === self::SAMEDIR_SINGLE_LCFIRST ? lcfirst($view) : $view;

		return [
			"$dir/$presenter.$view.latte",
		];
	}

	/**
	 * The reverse of viewCandidates(): the views of the template files listed where the formula puts them, held to
	 * VIEW_NAME_PATTERN.
	 *
	 * @param callable(string): bool $isDir
	 * @param callable(string): list<string> $listDirectory
	 * @return list<string>|null null for a known formula with no view axis; a view formula without an inverse throws
	 * @throws LogicException
	 */
	public static function offeredViews(
		string $formula,
		string $classFile,
		string $presenter,
		callable $isDir,
		callable $listDirectory,
		bool $sameDirectory
	): ?array
	{
		if ($formula === self::VENDOR_TWO_CANDIDATE) {
			$dir = self::templatesBase($classFile, $isDir, $sameDirectory);
			$scans = $dir === null
				? [[dirname($classFile), '']]
				: [
					["$dir/templates/$presenter", ''],
					["$dir/templates", "$presenter."],
				];
		} elseif ($formula === self::SAMEDIR_SINGLE || $formula === self::SAMEDIR_SINGLE_LCFIRST) {
			$scans = [[dirname($classFile), "$presenter."]];
		} elseif (in_array($formula, self::VIEW_FORMULAS, true)) {
			// @codeCoverageIgnoreStart every view formula has its branch above
			throw new LogicException("View formula $formula is on the view axis but has no inverse here.");
			// @codeCoverageIgnoreEnd
		} elseif (self::isKnown($formula)) {
			return null;
		} else {
			throw new LogicException("Unknown discovery formula $formula cannot be inverted.");
		}

		// Deduplicated as a list: a numeric view name would come back out of an array key as an int.
		$views = [];
		foreach ($scans as [$directory, $prefix]) {
			foreach ($listDirectory($directory) as $name) {
				$view = self::viewNameOf($name, $prefix);
				if (
					$view !== null
					&& ($formula !== self::SAMEDIR_SINGLE_LCFIRST || lcfirst($view) === $view)
					&& !in_array($view, $views, true)
				) {
					$views[] = $view;
				}
			}
		}

		sort($views, SORT_STRING);

		return $views;
	}

	private static function viewNameOf(string $name, string $prefix): ?string
	{
		$prefixLength = strlen($prefix);
		$suffixLength = strlen(TemplateDirectoryListing::SUFFIX);
		if (
			strlen($name) <= $prefixLength + $suffixLength
			|| strncmp($name, $prefix, $prefixLength) !== 0
			|| substr_compare($name, TemplateDirectoryListing::SUFFIX, -$suffixLength) !== 0
		) {
			return null;
		}

		$view = (string) substr($name, $prefixLength, -$suffixLength);

		return preg_match(self::VIEW_NAME_PATTERN, $view) === 1 ? $view : null;
	}

	/**
	 * @param callable(string): bool $isDir
	 * @return list<string>
	 */
	public static function layoutCandidates(
		string $classFile,
		string $module,
		string $presenter,
		callable $isDir,
		bool $sameDirectory,
		string $layout = 'layout'
	): array
	{
		if (strpbrk($layout, '/\\') !== false) {
			return [$layout];
		}

		$base = self::templatesBase($classFile, $isDir, $sameDirectory);
		if ($base === null) {
			$dir = dirname($classFile, 2);
			$list = [dirname($classFile) . "/@$layout.latte"];
			$templates = '';
		} else {
			$dir = $base;
			$list = [
				"$dir/templates/$presenter/@$layout.latte",
				"$dir/templates/$presenter.@$layout.latte",
			];
			$templates = '/templates';
		}

		while (true) {
			$list[] = "$dir$templates/@$layout.latte";
			$dir = dirname($dir);

			// The vendor do/while condition, its string truthiness spelled out.
			if ($dir === '' || $dir === '0' || $module === '' || $module === '0') {
				break;
			}

			[$module] = Helpers::splitName($module);
		}

		return $list;
	}

	/**
	 * @param callable(string): bool $isDir
	 */
	private static function templatesBase(string $classFile, callable $isDir, bool $sameDirectory): ?string
	{
		$dir = dirname($classFile);
		if ($isDir("$dir/templates")) {
			return $dir;
		}

		$parent = dirname($dir);

		return $sameDirectory && !$isDir("$parent/templates") ? null : $parent;
	}

	/**
	 * @param self::DIRNAME_LCFIRST|self::DIRNAME_TEMPLATES_LCFIRST $formula
	 */
	public static function conventionCandidate(string $formula, string $classFile, string $shortClassName): string
	{
		if ($formula === self::DIRNAME_LCFIRST) {
			return dirname($classFile) . DIRECTORY_SEPARATOR . lcfirst($shortClassName) . '.latte';
		}

		return dirname($classFile) . DIRECTORY_SEPARATOR . 'templates'
			. DIRECTORY_SEPARATOR
			. lcfirst($shortClassName) . '.latte';
	}

	/**
	 * The fixed second candidate of the shared-fallback formula, anchored at the file declaring the locator override.
	 */
	public static function conventionFallbackCandidate(string $declaringFile, string $sharedFallback): string
	{
		return dirname($declaringFile) . DIRECTORY_SEPARATOR . 'templates'
			. DIRECTORY_SEPARATOR
			. $sharedFallback;
	}

	/**
	 * The template the property's default names, or for null the lcfirst basename of the class's directory.
	 */
	public static function conventionPropertyCandidate(string $classFile, ?string $propertyValue): string
	{
		$path = dirname($classFile);
		$name = $propertyValue ?? lcfirst(basename($path, '.php'));

		return $path . DIRECTORY_SEPARATOR . $name . '.latte';
	}

}
