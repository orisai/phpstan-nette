<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use function array_key_exists;
use function array_merge;
use function in_array;

final class EdgeScope
{

	private const LAYOUT_TAGS = ['layout', 'extends'];

	/**
	 * The tags `orisai.nette.latte.includeIsolation` restricts to their explicit args.
	 */
	private const ISOLATING_TAGS = ['include', 'embed'];

	private function __construct()
	{
	}

	/**
	 * Whether the edge inherits the includer's top-level locals.
	 */
	public static function isLayoutTag(string $tag): bool
	{
		return in_array($tag, self::LAYOUT_TAGS, true);
	}

	/**
	 * The includer's context as the edge passes it on: a `{layout}`/`{extends}` of a template declaring `{parameters}`
	 * gets only those, as Latte hands the layout what the template's head extracted.
	 */
	public static function includerContext(
		IncludeTarget $site,
		TemplateContext $context,
		Declarations $includer
	): TemplateContext
	{
		$names = $includer->getParameterNames();

		return $names !== null && self::isLayoutTag($site->getTag()) ? $context->restrictedTo($names) : $context;
	}

	/**
	 * Whether the target sees the includer's variables at all (not a sandbox, not an isolated include).
	 */
	public static function inheritsScope(IncludeTarget $site, bool $includeIsolation): bool
	{
		$tag = $site->getTag();
		if ($tag === 'sandbox') {
			return false;
		}

		return !(
			$includeIsolation
			&& in_array($tag, self::ISOLATING_TAGS, true)
			&& $site->getKind() === IncludeTarget::KIND_STATIC_FILE
		);
	}

	/**
	 * The scope an edge provides to its target, before narrowing and the declared-target overlay.
	 *
	 * @param callable(): array<string, string> $includerTopLevelVars lazy: only layout/extends reads it
	 * @return array{vars: array<string, string>, namedKeys: array<string, string>, open: bool, maybe: array<string, array{string, string}>, opener: string|null} `maybe`: names an argument provides on some of its values only (type, why) that the target does not get otherwise; `opener`: why the arguments may provide any name, which leaves every inherited type unknown
	 */
	public static function resolve(
		IncludeTarget $site,
		TemplateContext $context,
		ArgTyper $argTyper,
		callable $includerTopLevelVars,
		bool $includeIsolation
	): array
	{
		$tag = $site->getTag();

		if ($tag === 'import') {
			return ['vars' => $context->getVars(), 'namedKeys' => [], 'open' => false, 'maybe' => [], 'opener' => null];
		}

		$typed = $argTyper->typeArgs($site, $context);

		if (in_array($tag, self::LAYOUT_TAGS, true)) {
			// The child's finished main scope with its top-level locals; only Latte 3.1 passes explicit args here.
			return self::overlay(array_merge($context->getVars(), $includerTopLevelVars()), $typed);
		}

		if ($tag === 'sandbox') {
			return self::overlay([], $typed);
		}

		if (
			$includeIsolation
			&& in_array($tag, self::ISOLATING_TAGS, true)
			&& $site->getKind() === IncludeTarget::KIND_STATIC_FILE
		) {
			return self::overlay([], $typed);
		}

		// An embed target sees only its explicit args at runtime; inheriting more can miss findings, never invent them.
		return self::overlay($context->getVars(), $typed);
	}

	/**
	 * @param array<string, string> $inherited
	 * @param array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null} $typed
	 * @return array{vars: array<string, string>, namedKeys: array<string, string>, open: bool, maybe: array<string, array{string, string}>, opener: string|null}
	 */
	private static function overlay(array $inherited, array $typed): array
	{
		if ($typed['open']) {
			foreach ($inherited as $name => $_) {
				$inherited[$name] = 'mixed';
			}
		}

		$namedKeys = $typed['vars'];
		$maybe = [];
		foreach ($typed['maybe'] as $name => [$type, $reason]) {
			if (array_key_exists($name, $inherited)) {
				$namedKeys[$name] = DeclarationInjector::flatUnion([$inherited[$name], $type]);
			} else {
				$maybe[$name] = [$type, $reason];
			}
		}

		return [
			'vars' => array_merge($inherited, $namedKeys),
			'namedKeys' => $namedKeys,
			'open' => $typed['open'],
			'maybe' => $maybe,
			'opener' => $typed['opener'],
		];
	}

}
