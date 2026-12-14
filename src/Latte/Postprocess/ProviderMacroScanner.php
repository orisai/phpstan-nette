<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use function in_array;

/**
 * Finds the compiled sites of every macro dereferencing a control-gated provider (uiControl, uiPresenter,
 * snippetDriver): scanRaw() before the eliminators, scanForms() after them.
 */
final class ProviderMacroScanner
{

	public const PROVIDER_UI_CONTROL = 'uiControl';

	public const PROVIDER_UI_PRESENTER = 'uiPresenter';

	public const PROVIDER_SNIPPET_DRIVER = 'snippetDriver';

	public const MACRO_CONTROL = '{control}';

	public const MACRO_LINK = '{link}/n:href';

	public const MACRO_PLINK = '{plink}';

	public const MACRO_IF_CURRENT = '{ifCurrent}';

	public const MACRO_FORM = '{form}';

	public const MACRO_SNIPPET = '{snippet}/{snippetArea}';

	/**
	 * @param array<Stmt> $stmts
	 * @return list<array{macro: string, provider: string, line: int}>
	 */
	public function scanRaw(array $stmts): array
	{
		$sites = [];

		foreach ((new NodeFinder())->findInstanceOf($stmts, MethodCall::class) as $call) {
			$classified = $this->classifyMethodCall($call);
			if ($classified !== null) {
				[$macro, $provider] = $classified;
				$sites[] = ['macro' => $macro, 'provider' => $provider, 'line' => $call->getStartLine()];
			}
		}

		return $sites;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return list<array{macro: string, provider: string, line: int}>
	 */
	public function scanForms(array $stmts): array
	{
		$sites = [];

		foreach ((new NodeFinder())->findInstanceOf($stmts, StaticCall::class) as $call) {
			if (
				!$call->class instanceof Name
				|| $call->class->toString() !== Helpers::class
				|| !$call->name instanceof Identifier
				|| $call->name->toString() !== 'form'
			) {
				continue;
			}

			$sites[] = [
				'macro' => self::MACRO_FORM,
				'provider' => self::PROVIDER_UI_CONTROL,
				'line' => $this->lineOf($call),
			];
		}

		return $sites;
	}

	/**
	 * @return array{string, string}|null
	 */
	private function classifyMethodCall(MethodCall $node): ?array
	{
		if (!$node->name instanceof Identifier) {
			return null;
		}

		$methodName = $node->name->toString();

		if (
			$methodName === 'getComponent'
			&& GlobalPropertyFetchMatcher::matches($node->var, self::PROVIDER_UI_CONTROL)
		) {
			return [self::MACRO_CONTROL, self::PROVIDER_UI_CONTROL];
		}

		if ($methodName === 'link' && GlobalPropertyFetchMatcher::matches($node->var, self::PROVIDER_UI_CONTROL)) {
			return [self::MACRO_LINK, self::PROVIDER_UI_CONTROL];
		}

		if ($methodName === 'link' && GlobalPropertyFetchMatcher::matches($node->var, self::PROVIDER_UI_PRESENTER)) {
			return [self::MACRO_PLINK, self::PROVIDER_UI_PRESENTER];
		}

		if (
			in_array($methodName, ['isLinkCurrent', 'getLastCreatedRequestFlag'], true)
			&& GlobalPropertyFetchMatcher::matches($node->var, self::PROVIDER_UI_PRESENTER)
		) {
			return [self::MACRO_IF_CURRENT, self::PROVIDER_UI_PRESENTER];
		}

		// enter() alone: every {snippet}/{snippetArea} shape calls it exactly once.
		if ($methodName === 'enter' && GlobalPropertyFetchMatcher::matches($node->var, self::PROVIDER_SNIPPET_DRIVER)) {
			return [self::MACRO_SNIPPET, self::PROVIDER_SNIPPET_DRIVER];
		}

		return null;
	}

	/** The line of a rebuilt Helpers call, which only its retained argument carries. */
	private function lineOf(StaticCall $call): int
	{
		$line = $call->getStartLine();
		if ($line > 0) {
			return $line;
		}

		$firstArg = $call->args[0] ?? null;

		return $firstArg instanceof Arg ? $firstArg->value->getStartLine() : $line;
	}

}
