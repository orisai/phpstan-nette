<?php declare(strict_types = 1);

// A sampling profiler for one PHP process, loaded by PHPStan as --autoload-file. A forked child sends SIGPROF to the
// process every SAMPLER_US microseconds; the handler takes a backtrace between opcodes and attributes the sample.
// Output: SAMPLER_OUT.<pid>.json: counts by domain|leafLib|leafExt|inTrace|fileKind, by traced body, by leaf function.
// The analysed file is set by OriPhpstan\Nette\Prof\SamplerFileRule (a FileNode rule).

if (getenv('SAMPLER_OUT') === false || getenv('SAMPLER_OUT') === '' || isset($GLOBALS['__sampler'])) {
	return;
}

$GLOBALS['__sampler'] = true;

final class Sampler
{

	/** @var array<string, int> */
	public static array $keys = [];

	/** @var array<string, int> */
	public static array $bodies = [];

	/** @var array<string, int> */
	public static array $leafFns = [];

	/** @var array<string, int> */
	public static array $libFns = [];

	public static int $n = 0;

	public static int $pid = 0;

	public static int $child = 0;

	public static ?string $file = null;

	/** @var array<string, array{string|null, string|null}> */
	private static array $classCache = [];

	/**
	 * @return array{string|null, string|null} domain marker, leaf category
	 */
	public static function classify(string $class, string $fn): array
	{
		$key = $class . '::' . $fn;
		if (isset(self::$classCache[$key])) {
			return self::$classCache[$key];
		}

		if (strncmp($class, 'OriPhpstan\\Nette\\', 17) !== 0) {
			return self::$classCache[$key] = [null, null];
		}

		$rel = str_replace('\\', '/', substr($class, 17));
		$m = static fn (string $re): bool => preg_match($re, $rel) === 1;
		$domain = null;
		if ($m('#^Prof/#')) {
			$leaf = 'prof';
		} elseif ($m('#^Tracing/Compose/(PathState|Flow)$#') && in_array($fn, ['joinedWith', 'joinedApart', 'unionLocals', 'add', 'addAll', 'absorb', 'absorbExits'], true)) {
			$leaf = 'core:join';
		} elseif ($m('#^Tracing/Compose/#')) {
			$leaf = 'core:compose';
		} elseif ($m('#^Tracing/Summary/(SummaryBuilder|MethodSummary|BodyNodes|ScopeAccess)$#')) {
			$leaf = 'core:summary';
		} elseif ($m('#^Tracing/Summary/MethodSummaries$#')) {
			$leaf = 'core:summaries-index';
		} elseif ($m('#^Tracing/Parse/#')) {
			$leaf = 'core:parse';
		} elseif ($m('#^Tracing/Dispatch/#')) {
			$leaf = 'core:dispatch';
		} elseif ($m('#^Tracing/#')) {
			$leaf = 'core:other';
		} elseif ($m('#^(NetteTracing/ComponentTree/ComponentTreeState|Forms/Tracing/FormsTraceState|Forms/Tracing/FieldRecord|Latte/Bridge/Tracing/(TemplateTraceState|TemplateRegistry)|Component/Tracing/AttachmentTraceState)$#') && in_array($fn, ['joinedWith', 'joinedApart', 'covers'], true)) {
			$leaf = 'core:join';
		} elseif ($m('#^NetteTracing/ComponentTree/#')) {
			$leaf = 'hooks:tree';
		} elseif ($m('#^NetteTracing/Lifecycle$#')) {
			$leaf = 'lifecycle';
		} elseif ($m('#^NetteTracing/#')) {
			$leaf = 'hooks:nette';
		} elseif ($m('#^Forms/Tracing/TracedFormShapes$#')) {
			$domain = $leaf = 'forms-trace';
		} elseif ($m('#^Forms/Tracing/FormShapeProjection$#')) {
			$leaf = 'forms-trace:projection';
		} elseif ($m('#^Forms/Tracing/#')) {
			$leaf = 'hooks:forms';
		} elseif ($m('#^Forms/Shapes/#')) {
			$leaf = 'forms-select';
		} elseif ($m('#^Forms/Cache/#')) {
			$leaf = 'store:forms';
		} elseif ($m('#^Forms/(Analyzer|Index|Graph|Inference)/#') || $m('#^Forms/Component/(ContainerModel|ConstructorFormShapeResolver|ConstructedFormShapeResolver|FormOriginTracer|TraitAwareMethodLocator|BuilderChainDetector|BuilderChainDetection|ComponentConstructionLocator|LiteralNameResolver|ReturnShapeSupport|RecursionCtx|InterproceduralShapeKey)$#')) {
			$domain = $leaf = 'forms-old';
		} elseif ($m('#^Forms/#')) {
			$domain = $leaf = 'forms-ext';
		} elseif ($m('#^Component/Tracing/TracedComponentChildren$#')) {
			$domain = $leaf = 'tree';
		} elseif ($m('#^Component/Tracing/AttachmentTracer$#')) {
			$domain = $leaf = 'attach';
		} elseif ($m('#^Component/Tracing/Attachment#')) {
			$leaf = 'hooks:attach';
		} elseif ($m('#^Component/Tracing/Events/#')) {
			$domain = $leaf = 'events';
		} elseif ($m('#^Component/(Adds/|ComponentAddsJudgementRule$)#')) {
			$domain = $leaf = 'adds';
		} elseif ($m('#^Component/#')) {
			$domain = $leaf = 'component-ext';
		} elseif ($m('#^Latte/Bridge/(Tracing/RenderContextTracer|RenderFactsAssembler)$#')) {
			$domain = $leaf = 'latte-trace';
		} elseif ($m('#^Latte/Bridge/Tracing/ScopeValueTyper$#')) {
			$domain = $leaf = 'latte-values';
		} elseif ($m('#^Latte/Bridge/Tracing/AssignedValueTyper$#')) {
			$leaf = 'latte-typer';
		} elseif ($m('#^Latte/Bridge/Tracing/#')) {
			$leaf = 'hooks:latte';
		} elseif ($m('#^Latte/Bridge/Discovery/PreAnalysisIndexBuilder$#')) {
			$domain = $leaf = 'latte-prebuild';
		} elseif ($m('#^Latte/Bridge/Discovery/#')) {
			$domain = $leaf = 'latte-discovery';
		} elseif ($m('#^Latte/(Bridge/PhpFactsCache|Cache/)#')) {
			$leaf = 'store:latte';
		} elseif ($m('#^Latte/Bridge/#')) {
			$domain = $leaf = 'latte-bridge';
		} elseif ($m('#^Latte/#')) {
			$domain = $leaf = 'latte-compile';
		} elseif ($m('#^LatteForms/#')) {
			$domain = $leaf = 'latte-forms';
		} elseif ($m('#^LatteComponent/#')) {
			$domain = $leaf = 'latte-component';
		} elseif ($m('#^(Dic|DicTracing)/#')) {
			$domain = $leaf = 'dic';
		} elseif ($m('#^Tracing/Support/FileHashes$#')) {
			$leaf = 'store:hash';
		} else {
			$leaf = 'lib-other:' . explode('/', $rel)[0];
		}

		return self::$classCache[$key] = [$domain, $leaf];
	}

	public static function ext(string $class, string $fn): string
	{
		if ($class === '') {
			return 'fn:' . (in_array($fn, ['serialize', 'unserialize', 'md5', 'sha1', 'file_get_contents', 'file_put_contents', 'json_encode', 'json_decode', 'preg_match', 'preg_replace', 'token_get_all', 'hash_file', 'array_merge', 'ksort', 'sort', 'is_file', 'realpath', 'spl_object_id', 'in_array', 'array_key_exists', 'count', 'strtolower'], true) ? $fn : 'other');
		}

		$class = ltrim($class, '\\');
		foreach ([
			'PhpParser\\' => 'php-parser',
			'PHPStan\\Parser\\' => 'php-parser',
			'PHPStan\\BetterReflection\\' => 'reflection',
			'PHPStan\\Reflection\\' => 'reflection',
			'PHPStan\\Analyser\\' => 'scope',
			'PHPStan\\Type\\' => 'types',
			'PHPStan\\Rules\\' => 'rules',
			'PHPStan\\' => 'phpstan-other',
			'Latte\\' => 'latte-vendor',
			'ShipMonk\\' => 'dead-code',
			'Nette\\' => 'nette-vendor',
			'OriPhpstan\\' => 'lib',
		] as $prefix => $bucket) {
			if (strncmp($class, $prefix, strlen($prefix)) === 0) {
				return $bucket;
			}
		}

		return strncmp($class, '_PHPStan_', 9) === 0 ? 'phpstan-scoped-vendor' : 'other';
	}

	public static function sample(): void
	{
		self::$n++;
		if (self::$file !== null && substr(self::$file, -6) === '.latte' && getenv('SAMPLER_LATTE') !== '1') {
			self::$keys['latte-file|unsampled|-|-|latte|latte-file|-'] = (self::$keys['latte-file|unsampled|-|-|latte|latte-file|-'] ?? 0) + 1;

			return;
		}

		$bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
		$file = self::$file;
		$fileKind = 'none';
		if ($file !== null) {
			$fileKind = 'other';
			foreach (['.latte' => 'latte', '/Model/' => 'model', '/Presenters/' => 'presenter', '/Control/' => 'control', '/scripts/' => 'script', '/Forms/' => 'forms'] as $needle => $kind) {
				if (strpos($file, $needle) !== false) {
					$fileKind = $kind;

					break;
				}
			}
		}

		$domain = null;
		$outer = null;
		$leafLib = null;
		$leafExt = null;
		$libFn = null;
		$inComposer = false;
		foreach ($bt as $i => $f) {
			if ($i <= 1) {
				continue;
			}

			$class = $f['class'] ?? '';
			$fn = $f['function'];
			if ($leafExt === null) {
				$leafExt = self::ext($class, $fn);
				$leafFn = ($class !== '' ? $class . '::' : '') . $fn;
				self::$leafFns[$leafFn] = (self::$leafFns[$leafFn] ?? 0) + 1;
			}

			if (in_array($class, ['OriPhpstan\\Nette\\Latte\\Rule\\LatteFixStrippingRule', 'OriPhpstan\\Nette\\Latte\\Rule\\LatteProvenanceTipRule', 'OriPhpstan\\Nette\\Latte\\FixSupport', 'OriPhpstan\\Nette\\Latte\\Rule\\LatteFixStrippingRegistry', 'OriPhpstan\\Nette\\Latte\\Rule\\LatteProvenanceTipRegistry'], true) || ($class === '' && $fn === 'array_map' && $i === 2)) {
				if ($i === 2 || ($leafLib === null && $leafExt !== null && strncmp($leafExt, 'fn:', 3) === 0)) {
					$domain = $leafLib = $outer = 'rule-decorators';
					$libFn = $class . '::' . $fn;

					break;
				}

				continue;
			}

			if ($class === 'OriPhpstan\\Nette\\Tracing\\Compose\\Composer') {
				$inComposer = true;
			}

			[$d, $l] = self::classify($class, $fn);
			if ($l !== null && $leafLib === null) {
				$leafLib = $l;
				$libFn = $class . '::' . $fn;
			}

			if ($d !== null) {
				$domain ??= $d;
				$outer = $d;
			}
		}

		if ($libFn !== null) {
			self::$libFns[$libFn] = (self::$libFns[$libFn] ?? 0) + 1;
		}

		$k = ($domain ?? ($leafLib === null ? 'phpstan' : 'unmarked')) . '|' . ($leafLib ?? '-') . '|' . ($leafExt ?? '-') . '|' . ($inComposer ? 'trace' : '-') . '|' . $fileKind . '|' . ($outer ?? ($leafLib === null ? 'phpstan' : 'unmarked')) . '|' . ($inComposer && class_exists('OriPhpstan\\Nette\\Prof\\TP', false) ? \OriPhpstan\Nette\Prof\TP::currentTrace() : '-');
		self::$keys[$k] = (self::$keys[$k] ?? 0) + 1;
		if ($inComposer && class_exists('OriPhpstan\\Nette\\Prof\\TP', false)) {
			$bk = \OriPhpstan\Nette\Prof\TP::currentTrace() . ' ' . (\OriPhpstan\Nette\Prof\TP::currentBody() ?? '(entry program)');
			self::$bodies[$bk] = (self::$bodies[$bk] ?? 0) + 1;
		}
	}

	public static function dump(): void
	{
		if (getmypid() !== self::$pid) {
			return;
		}

		pcntl_signal(SIGPROF, SIG_IGN);
		if (self::$child > 0) {
			posix_kill(self::$child, SIGKILL);
		}

		arsort(self::$leafFns);
		arsort(self::$libFns);
		arsort(self::$bodies);
		file_put_contents(getenv('SAMPLER_OUT') . '.' . getmypid() . '.json', json_encode([
			'n' => self::$n,
			'interval_us' => (int) getenv('SAMPLER_US'),
			'keys' => self::$keys,
			'leafFns' => array_slice(self::$leafFns, 0, 400, true),
			'libFns' => array_slice(self::$libFns, 0, 400, true),
			'bodies' => self::$bodies,
		], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
	}

}

Sampler::$pid = getmypid();
$interval = (int) (getenv('SAMPLER_US') ?: 2000);
pcntl_async_signals(true);
pcntl_signal(SIGPROF, static function (): void {
	Sampler::sample();
});
register_shutdown_function([Sampler::class, 'dump']);
$parent = getmypid();
$child = pcntl_fork();
if ($child === 0) {
	pcntl_signal(SIGPROF, SIG_IGN);
	while (posix_getppid() === $parent) {
		usleep($interval);
		if (!posix_kill($parent, SIGPROF)) {
			break;
		}
	}

	posix_kill(getmypid(), SIGKILL);
}

Sampler::$child = $child;
