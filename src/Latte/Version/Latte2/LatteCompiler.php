<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\CompileException;
use Latte\Compiler;
use Latte\Macro;
use Latte\Macros\BlockMacros;
use Latte\Macros\CoreMacros;
use Latte\Runtime\Defaults;
use Latte\Token;
use LogicException;
use Nette\Bridges\ApplicationLatte\UIMacros;
use Nette\Bridges\CacheLatte\CacheMacro;
use Nette\Bridges\FormsLatte\FormMacros;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Compile\CompileResult;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Compile\EngineMessage;
use OriPhpstan\Nette\Latte\Compile\GeneratedSyntaxCheck;
use OriPhpstan\Nette\Latte\Compile\VendorCompileFailure;
use OriPhpstan\Nette\Latte\Compile\VendorErrorContainment;
use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use Throwable;
use function array_keys;
use function array_merge;
use function get_class;
use function implode;
use function in_array;
use function is_callable;
use function ksort;
use function preg_match;
use function preg_quote;
use function sha1;
use function sort;
use function strpos;
use function version_compare;
use const E_USER_DEPRECATED;
use const SORT_STRING;

final class LatteCompiler
{

	private const MAX_UNKNOWN_MACRO_RETRIES = 20;

	private const CACHE_NODE_ID = 'latte-compile';

	private const SANDBOX_DISABLED_SINCE = '2.11.8';

	/**
	 * The macro set classes a harvested set is never reinstalled as: the built-ins and the vendor CacheMacro,
	 * which DeterministicCacheMacro replaces under the 'cache' name.
	 */
	private const PROTECTED_MACRO_SET_CLASSES = [
		CoreMacros::class,
		BlockMacros::class,
		UIMacros::class,
		FormMacros::class,
		CacheMacro::class,
	];

	private ?LatteAnalysisCache $cache;

	private ?CustomsHarvester $harvester;

	private ?DiscoveryStore $discoveryStore;

	private bool $discoveryStoreEnabled;

	private ?CaseMismatchScanner $caseMismatchScanner = null;

	private GeneratedSyntaxCheck $syntaxCheck;

	public function __construct(
		?LatteAnalysisCache $cache = null,
		?CustomsHarvester $harvester = null,
		?DiscoveryStore $discoveryStore = null,
		bool $discoveryStoreEnabled = false
	)
	{
		$this->cache = $cache;
		$this->harvester = $harvester;
		$this->discoveryStore = $discoveryStore;
		$this->discoveryStoreEnabled = $discoveryStoreEnabled;
		$this->syntaxCheck = new GeneratedSyntaxCheck();
	}

	private function caseMismatchScanner(): CaseMismatchScanner
	{
		if ($this->caseMismatchScanner === null) {
			$this->caseMismatchScanner = new CaseMismatchScanner(
				$this->harvester !== null ? $this->harvester->harvest() : null,
			);
		}

		return $this->caseMismatchScanner;
	}

	public function harvestSalt(): string
	{
		return ($this->harvester !== null ? $this->harvester->harvest() : HarvestedCustoms::empty())->getSaltHash();
	}

	public function compile(string $latteSource, string $className, string $cacheIdentity = ''): CompileResult
	{
		if ($this->cache === null) {
			return $this->doCompile($latteSource, $className);
		}

		// A cached result bakes in harvest-dependent shapes (native macros or passthrough, unknownMacro, caseMismatch).
		$harvestSalt = $this->harvestSalt();
		// Per template: this cache persists across runs, and a store-wide hash would evict every entry on any record
		// change.
		$discoverySalt = $this->discoveryStoreEnabled && $this->discoveryStore !== null
			? $this->discoveryStore->recordsSaltForTemplateClass($className)
			: 'disabled';
		$contentHash = implode('|', [sha1($latteSource), $className, $harvestSalt, $discoverySalt, $cacheIdentity]);

		/** @var array{result: CompileResult}|null $cached */
		$cached = $this->cache->readContentAddressed($contentHash, self::CACHE_NODE_ID);
		if ($cached !== null) {
			return $cached['result'];
		}

		$result = $this->doCompile($latteSource, $className);

		if ($result->getPhpSource() !== null) {
			$this->cache->writeContentAddressed($contentHash, self::CACHE_NODE_ID, ['result' => $result]);
		}

		return $result;
	}

	private function doCompile(string $latteSource, string $className): CompileResult
	{
		$configured = new ConfiguredParser($this->harvester);
		$parser = $configured->create();
		$contentType = $configured->contentType();

		try {
			$tokens = $parser->parse($latteSource);
		} catch (Throwable $e) {
			return CompileResult::failure(
				$className,
				new Diagnostic(
					'orisai.nette.latte.parseError',
					VendorCompileFailure::message($e),
					$this->recoverLine($parser->getLine()),
				),
			);
		}

		$diagnostics = [];
		$passthroughNames = [];
		$line = 1;

		for ($attempt = 0; $attempt <= self::MAX_UNKNOWN_MACRO_RETRIES; $attempt++) {
			try {
				$compiler = $this->createCompiler($passthroughNames);
				if ($contentType !== null) {
					$compiler->setContentType($contentType);
				}
			} catch (LogicException $e) {
				// addMacro() rejects some names matchUnknownName() extracts (a leading digit); $line is set by the previous
				// attempt.
				return CompileResult::failure(
					$className,
					new Diagnostic(
						'orisai.nette.latte.parseError',
						EngineMessage::withoutPosition($e->getMessage()),
						$line,
					),
				);
			}

			$deprecations = [];

			try {
				$phpSource = VendorErrorContainment::run(
					static fn (): string => $compiler->compile(
						self::attemptTokens($tokens, $passthroughNames),
						$className,
						null,
						false,
					),
					// Every other severity, the stock case-mismatch warnings included, is contained, never reported.
					function (int $severity, string $message) use ($compiler, &$deprecations): void {
						if ($severity === E_USER_DEPRECATED) {
							$deprecations[] = new Diagnostic(
								'orisai.nette.latte.deprecated',
								EngineMessage::withoutPosition($message),
								$this->recoverLine($compiler->getLine()),
							);
						}
					},
				);

				$syntaxError = $this->syntaxCheck->check($phpSource, ShapeFamily::LINE_MARKER_PATTERN_LINE);
				if ($syntaxError !== null) {
					return CompileResult::failure($className, $syntaxError);
				}

				$caseMismatchDiagnostics = $this->caseMismatchScanner()->scan($tokens);

				return CompileResult::success(
					$phpSource,
					$className,
					array_merge(
						$diagnostics,
						$deprecations,
						$caseMismatchDiagnostics,
						self::disabledSandboxes($compiler),
					),
					self::tagUses($compiler, $passthroughNames),
				);
			} catch (CompileException $e) {
				$line = $this->recoverLine($compiler->getLine());
				$unknownName = $this->matchUnknownName($e->getMessage());

				if ($unknownName === null) {
					return CompileResult::failure(
						$className,
						new Diagnostic(
							'orisai.nette.latte.parseError',
							EngineMessage::withoutPosition($e->getMessage()),
							$line,
						),
					);
				}

				$diagnostics[] = new Diagnostic(
					'orisai.nette.latte.unknownMacro',
					"Unknown Latte macro or attribute '$unknownName'.",
					$line,
				);
				$passthroughNames[$unknownName] = $this->hasClosingTag($latteSource, $unknownName);
			} catch (Throwable $e) {
				return CompileResult::failure(
					$className,
					new Diagnostic(
						'orisai.nette.latte.parseError',
						VendorCompileFailure::message($e),
						$this->recoverLine($compiler->getLine()),
					),
				);
			}
		}

		return CompileResult::failure(
			$className,
			new Diagnostic('orisai.nette.latte.parseError', 'Too many unknown macros.', 1),
		);
	}

	/**
	 * @return list<Diagnostic>
	 */
	private static function disabledSandboxes(RecordingCompiler $compiler): array
	{
		$latte = NetteInstalledVersions::get()->getVersion('latte/latte');
		if ($latte === null || version_compare($latte, self::SANDBOX_DISABLED_SINCE, '<')) {
			return [];
		}

		$diagnostics = [];
		foreach ($compiler->getSandboxLines() as $line) {
			$diagnostics[] = new Diagnostic(
				'orisai.nette.latte.disabledSandbox',
				'Tag {sandbox} always throws an exception, the installed Latte does not support it.',
				$line,
				'Latte 2 disables {sandbox} since ' . self::SANDBOX_DISABLED_SINCE . ' as insecure, Latte 3 supports it.',
			);
		}

		return $diagnostics;
	}

	/**
	 * A fresh copy of the tokens per attempt, as the compiler rewrites them in place; an unknown tag with no closing
	 * tag in the source is written as `{name /}`.
	 *
	 * @param array<Token> $tokens
	 * @param array<string, bool> $passthroughNames
	 * @return list<Token>
	 */
	private static function attemptTokens(array $tokens, array $passthroughNames): array
	{
		$copies = [];
		foreach ($tokens as $token) {
			$copy = clone $token;
			if (
				$copy->type === Token::MACRO_TAG
				&& !$copy->closing
				&& ($passthroughNames[$copy->name] ?? true) === false
			) {
				$copy->empty = true;
			}

			$copies[] = $copy;
		}

		return $copies;
	}

	/** Whether the source holds a closing tag of the name, its own or {/}, as Latte3Compiler decides it. */
	private function hasClosingTag(string $source, string $name): bool
	{
		return preg_match('~\{/(?:' . preg_quote($name, '~') . '(?![\w:.-])|\s*\})~', $source) === 1;
	}

	/**
	 * @param array<string, bool> $passthroughNames
	 */
	private function createCompiler(array $passthroughNames): RecordingCompiler
	{
		$compiler = new RecordingCompiler();
		CoreMacros::install($compiler);
		BlockMacros::install($compiler);
		UIMacros::install($compiler);
		FormMacros::install($compiler);
		$compiler->addMacro('cache', new DeterministicCacheMacro());
		$compiler->setFunctions(array_keys((new Defaults())->getFunctions()));

		$this->installHarvestedMacroSets($compiler);

		foreach (array_keys($passthroughNames) as $name) {
			$compiler->addMacro($name, new PassthroughMacro(), Macro::AUTO_CLOSE);
		}

		return $compiler;
	}

	/**
	 * @param array<string, bool> $passthroughNames
	 * @return array<string, list<int>>
	 */
	private static function tagUses(RecordingCompiler $compiler, array $passthroughNames): array
	{
		$core = new Compiler();
		CoreMacros::install($core);
		BlockMacros::install($core);
		$coreNames = $core->getMacros();

		$uses = [];
		foreach ($compiler->getExpanded() as [$name, $line]) {
			if (isset($coreNames[$name]) || isset($passthroughNames[$name])) {
				continue;
			}

			$uses[$name][$line] = $line;
		}

		ksort($uses, SORT_STRING);
		$sorted = [];
		foreach ($uses as $name => $lines) {
			sort($lines);
			$sorted[$name] = $lines;
		}

		return $sorted;
	}

	/**
	 * Installs every harvested macro set fresh by `X::install($compiler)`, after the built-ins as at runtime, so a
	 * set reclaiming a built-in name wins.
	 */
	private function installHarvestedMacroSets(Compiler $compiler): void
	{
		$harvester = $this->harvester;

		if ($harvester === null) {
			return;
		}

		// A third-party install() may trigger_error(); no diagnostic sink exists before a node compiles, so every
		// severity is dropped.
		VendorErrorContainment::run(
			static function () use ($compiler, $harvester): void {
				$installedClasses = [];
				foreach ($harvester->harvest()->getMacroSets() as $macroSet) {
					$class = get_class($macroSet);

					if (isset($installedClasses[$class]) || in_array($class, self::PROTECTED_MACRO_SET_CLASSES, true)) {
						continue;
					}

					$installedClasses[$class] = true;

					if (!is_callable([$class, 'install'])) {
						continue;
					}

					try {
						$class::install($compiler);
					} catch (Throwable $e) {
						continue;
					}
				}
			},
			static function (int $severity, string $message): void {
			},
		);
	}

	/**
	 * @return string|null the unknown tag of the compile error message, null for an unescaped brace in a <script> or
	 *     <style>
	 */
	private function matchUnknownName(string $message): ?string
	{
		if (strpos($message, '(in JavaScript or CSS') !== false) {
			return null;
		}

		if (preg_match('~Unknown (?:macro|tag) \{(?:/)?([\w:.-]+)~', $message, $m) === 1) {
			return $m[1];
		}

		if (preg_match('~Unknown attribute n:(?:inner-|tag-)?([\w:.-]+)~', $message, $m) === 1) {
			return $m[1];
		}

		return null;
	}

	private function recoverLine(?int $line): int
	{
		return $line !== null && $line > 0 ? $line : 1;
	}

}
