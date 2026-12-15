<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Forms\Cache\FingerprintValidator;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\InterproceduralShapeKey;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\File\FileFinder;
use Throwable;
use function array_keys;
use function array_merge;
use function array_pop;
use function count;
use function implode;
use function is_array;
use function ksort;
use function sha1;
use function sort;
use function strcmp;

/**
 * The order-independent fold over the registration facts of every file of the declared paths: the sites contributing
 * to each interprocedural key, and a fingerprint of each contributor set.
 */
class RegistrationIndex implements FingerprintValidator
{

	/** @var list<string> */
	private array $analysedPaths;

	private FileFinder $fileFinder;

	private FileFactIndex $facts;

	private ?FormShapeCache $cache;

	private ?OpenQuestions $questions;

	private FileHashes $fileHashes;

	private bool $built = false;

	/** @var array<string, list<array{file: string, fact: RegistrationFact}>> */
	private array $handlerContrib = [];

	/** @var array<string, list<array{file: string, fact: RegistrationFact}>> */
	private array $passThroughContrib = [];

	/** @var list<array{file: string, fact: RegistrationFact}> */
	private array $pendingHandler = [];

	/** @var list<array{file: string, fact: RegistrationFact}> */
	private array $pendingPassThrough = [];

	/** @var array<string, list<array{file: string, fact: RegistrationFact}>> */
	private array $mutationContrib = [];

	/** @var list<array{file: string, fact: RegistrationFact}> */
	private array $pendingMutation = [];

	/** @var list<RegistrationFact> */
	private array $pendingParamMutation = [];

	/** @var array<string, list<string>> */
	private array $traitUsers = [];

	/** @var array<string, true> */
	private array $traitNames = [];

	/** @var list<string>|null */
	private ?array $unprimed = null;

	/** @var array<string, string>|null content hash => the first file of the universe with it */
	private ?array $firstOfSource = null;

	private int $primed = 0;

	/**
	 * @param list<string> $analysedPaths
	 */
	public function __construct(
		array $analysedPaths,
		FileFinder $fileFinder,
		FileFactIndex $facts,
		?FormShapeCache $cache = null,
		?OpenQuestions $questions = null,
		?FileHashes $fileHashes = null
	)
	{
		$this->analysedPaths = $analysedPaths;
		$this->fileFinder = $fileFinder;
		$this->facts = $facts;
		// Null only in direct unit construction, which drives the raw fold.
		$this->cache = $cache;
		$this->questions = $questions;
		$this->fileHashes = $fileHashes ?? new FileHashes();
	}

	/**
	 * @return list<array{file: string, fact: RegistrationFact}>
	 */
	public function handlerSites(string $class, string $method, int $paramIdx): array
	{
		$this->build();

		return $this->handlerContrib[InterproceduralShapeKey::forMethodParam($class, $method, $paramIdx)] ?? [];
	}

	/**
	 * Pass-through edges keyed by the class the call textually sits in, before the analysed-paths gate the reader applies
	 * on the callee's declaring file.
	 *
	 * @return list<array{file: string, fact: RegistrationFact}>
	 */
	public function passThroughEdgesInto(string $class, string $method, int $paramIdx): array
	{
		$this->build();

		return $this->passThroughContrib[InterproceduralShapeKey::forMethodParam($class, $method, $paramIdx)] ?? [];
	}

	/**
	 * Every site that mutates a component tree through an access to a component of this name, the wildcard sites
	 * included; the owner is carried on the fact for the caller to resolve.
	 *
	 * @return list<array{file: string, fact: RegistrationFact}>
	 */
	public function componentMutationSites(string $componentName): array
	{
		$this->build();

		$sites = $this->mutationContrib[$componentName] ?? [];
		if ($componentName === RegistrationFact::MUTATED_ANY) {
			return $sites;
		}

		return array_merge($sites, $this->mutationContrib[RegistrationFact::MUTATED_ANY] ?? []);
	}

	public function fingerprint(string $ipKey): string
	{
		$this->build();

		$ids = [];
		$mutatedName = InterproceduralShapeKey::componentMutationName($ipKey);
		if ($mutatedName !== null) {
			foreach ($this->componentMutationSites($mutatedName) as $entry) {
				$ids[$this->contributorId($entry)] = true;
			}
		}

		foreach ($this->handlerContrib[$ipKey] ?? [] as $entry) {
			$ids[$this->contributorId($entry)] = true;
		}

		foreach ($this->passThroughContrib[$ipKey] ?? [] as $entry) {
			$ids[$this->contributorId($entry)] = true;
		}

		$keys = array_keys($ids);
		sort($keys);

		return sha1(implode("\n", $keys));
	}

	/**
	 * The key's contributor fingerprint over the current universe, for DependencyRecorder's entry validation.
	 *
	 * @return string|null null when the universe cannot be folded, so the entry is treated as invalid
	 */
	public function currentFingerprint(string $ipKey): ?string
	{
		try {
			return $this->fingerprint($ipKey);
		} catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * Reads the facts of the universe's files up to this one ahead of the fold, in the fold's order (of two files of one
	 * source, the first records the shared entry's dependencies).
	 */
	public function prime(string $file): void
	{
		if ($this->built) {
			return;
		}

		$this->unprimed ??= $this->enumerateUniverse();
		$count = count($this->unprimed);
		while ($this->primed < $count && strcmp($this->unprimed[$this->primed], $file) <= 0) {
			$next = $this->unprimed[$this->primed++];
			$this->facts->factsFor($next, $this->contentHash($next));
		}
	}

	/**
	 * Stores the facts of one file of the universe, for prime() in the process that forked this one to read; of two
	 * files of one source only the first in the fold's order, the one prime() computes it for.
	 */
	public function store(string $file): void
	{
		if ($this->built) {
			return;
		}

		if ($this->firstOfSource === null) {
			$this->firstOfSource = [];
			foreach ($this->unprimed ??= $this->enumerateUniverse() as $universeFile) {
				$this->firstOfSource[self::contentHash($universeFile)] ??= $universeFile;
			}
		}

		$hash = self::contentHash($file);
		if (($this->firstOfSource[$hash] ?? null) === $file) {
			$this->facts->factsFor($file, $hash);
		}
	}

	/**
	 * Builds the index in the main process after the pre-analysis pass, for forked workers to inherit and spawned ones
	 * to read from the cache.
	 */
	public function prepare(): void
	{
		$this->build();
	}

	/**
	 * @return list<string>
	 */
	protected function enumerateUniverse(): array
	{
		$files = $this->fileFinder->findFiles($this->analysedPaths)->getFiles();
		sort($files);

		return $files;
	}

	private function build(): void
	{
		if ($this->built) {
			return;
		}

		$this->built = true;

		$hashes = $this->hashes();

		// The fold is a pure function of the manifest (sorted file => content hash, config identity).
		$maps = $this->cache === null
			? $this->fold($hashes)
			: $this->cache->rememberRegistrationIndex($this->manifest($hashes), fn (): array => $this->fold($hashes));

		$this->handlerContrib = $this->hydrate($maps['h']);
		$this->passThroughContrib = $this->hydrate($maps['p']);
		$this->mutationContrib = $this->hydrate($maps['m']);
	}

	/**
	 * @return array<string, string> file => content hash, in enumeration order
	 */
	private function hashes(): array
	{
		// A missing file falls back to hashing its path so its later appearance still moves the manifest.
		$hashes = [];
		foreach ($this->unprimed ?? $this->enumerateUniverse() as $file) {
			$hashes[$file] = $this->contentHash($file);
		}

		return $hashes;
	}

	/**
	 * @param array<string, string> $hashes file => content hash, in enumeration order
	 * @return array{h: array<string, list<array{file: string, fact: array<string, mixed>}>>, p: array<string, list<array{file: string, fact: array<string, mixed>}>>, m: array<string, list<array{file: string, fact: array<string, mixed>}>>}
	 */
	private function fold(array $hashes): array
	{
		if ($this->questions !== null) {
			$this->questions->computing('registration fold');
		}

		foreach ($hashes as $file => $hash) {
			foreach ($this->facts->factsFor($file, $hash) as $fact) {
				$this->collect($file, $fact);
			}
		}

		$handler = [];
		foreach ($this->pendingHandler as $entry) {
			$fact = $entry['fact'];
			foreach ($this->targetClasses($fact->getRegisteringClass()) as $class) {
				$key = $fact->getEventProperty() === RegistrationRecognizer::BUTTON_EVENT
					? InterproceduralShapeKey::forButtonHandlerForm($class, $fact->getHandlerMethod())
					: InterproceduralShapeKey::forMethodParam($class, $fact->getHandlerMethod(), 0);
				$handler[$key][] = ['file' => $entry['file'], 'fact' => $this->reKeyHandler($fact, $class)];
			}
		}

		$passThrough = [];
		foreach ($this->pendingPassThrough as $entry) {
			$fact = $entry['fact'];
			foreach ($this->targetClasses($fact->getCalleeClass()) as $class) {
				$key = InterproceduralShapeKey::forMethodParam(
					$class,
					$fact->getCalleeMethod(),
					$fact->getCalleeParamIdx(),
				);
				$passThrough[$key][] = ['file' => $entry['file'], 'fact' => $this->reKeyPassThrough($fact, $class)];
			}
		}

		$mutatingCallees = $this->mutatingCalleeKeys();

		$mutation = [];
		foreach ($this->pendingMutation as $entry) {
			$fact = $entry['fact'];
			$handOver = $fact->getHandOverCallee();
			if ($handOver !== null && !isset($mutatingCallees[$handOver])) {
				continue;
			}

			foreach ($this->targetClasses($fact->getMutatingClass()) as $class) {
				$mutation[$fact->getMutatedComponent()][] = [
					'file' => $entry['file'],
					'fact' => $this->reKeyMutation($fact, $class),
				];
			}
		}

		return [
			'h' => $this->finalize($handler),
			'p' => $this->finalize($passThrough),
			'm' => $this->finalize($mutation),
		];
	}

	/**
	 * @param array<string, string> $hashes
	 */
	private function manifest(array $hashes): string
	{
		$files = array_keys($hashes);
		sort($files);

		$parts = [];
		foreach ($files as $file) {
			$parts[] = $file . "\x1f" . $hashes[$file];
		}

		// The fold consumes the per-file fact entries, so their config identity must salt the blob key too.
		$parts[] = "\x1f" . $this->facts->configIdentity();

		return sha1(implode("\n", $parts));
	}

	private function collect(string $file, RegistrationFact $fact): void
	{
		switch ($fact->getKind()) {
			case RegistrationFact::KIND_TRAIT_USE:
				$this->traitUsers[$fact->getTraitName()][] = $fact->getClassName();
				$this->traitNames[$fact->getTraitName()] = true;

				break;
			case RegistrationFact::KIND_EVENT_HANDLER:
				$this->pendingHandler[] = ['file' => $file, 'fact' => $fact];

				break;
			case RegistrationFact::KIND_PARAM_PASS_THROUGH:
				$this->pendingPassThrough[] = ['file' => $file, 'fact' => $fact];

				break;
			case RegistrationFact::KIND_COMPONENT_MUTATION:
				$this->pendingMutation[] = ['file' => $file, 'fact' => $fact];

				break;
			case RegistrationFact::KIND_PARAM_MUTATION:
				$this->pendingParamMutation[] = $fact;

				break;
		}
	}

	/**
	 * The callee keys whose argument is registered on: the parameters a method mutates itself, closed over the
	 * parameters handed on to them (bounded by the hand-over count).
	 *
	 * @return array<string, true>
	 */
	private function mutatingCalleeKeys(): array
	{
		$mutated = [];
		$handOvers = [];
		foreach ($this->pendingParamMutation as $fact) {
			$callee = $fact->getHandOverCallee();
			if ($callee === null) {
				$mutated[$fact->getParamKey()] = true;
			} else {
				$handOvers[] = [$fact->getParamKey(), $callee];
			}
		}

		for ($round = count($handOvers); $round > 0; $round--) {
			$changed = false;
			foreach ($handOvers as [$paramKey, $callee]) {
				if (isset($mutated[$callee]) && !isset($mutated[$paramKey])) {
					$mutated[$paramKey] = true;
					$changed = true;
				}
			}

			if (!$changed) {
				break;
			}
		}

		return $mutated;
	}

	/**
	 * The concrete classes a fact keyed on the class belongs to: itself, or every class transitively using the trait.
	 *
	 * @return list<string>
	 */
	private function targetClasses(string $keyingClass): array
	{
		if (!isset($this->traitNames[$keyingClass])) {
			return [$keyingClass];
		}

		$concrete = [];
		$visited = [$keyingClass => true];
		$queue = [$keyingClass];
		while ($queue !== []) {
			$trait = array_pop($queue);
			foreach ($this->traitUsers[$trait] ?? [] as $user) {
				if (isset($visited[$user])) {
					continue;
				}

				$visited[$user] = true;
				if (isset($this->traitNames[$user])) {
					$queue[] = $user;
				} else {
					$concrete[$user] = true;
				}
			}
		}

		return array_keys($concrete);
	}

	private function reKeyHandler(RegistrationFact $fact, string $class): RegistrationFact
	{
		if ($fact->getRegisteringClass() === $class && $fact->getHandlerClass() === $class) {
			return $fact;
		}

		return RegistrationFact::eventHandlerRegistration(
			$class,
			$fact->getRegisteringMethod(),
			$fact->getFormVar(),
			$class,
			$fact->getHandlerMethod(),
			$fact->getEventProperty(),
		);
	}

	private function reKeyMutation(RegistrationFact $fact, string $class): RegistrationFact
	{
		if ($fact->getMutatingClass() === $class) {
			return $fact;
		}

		return RegistrationFact::componentMutation(
			$class,
			$fact->getOwnerScope(),
			$fact->getOwnerComponent(),
			$fact->getMutatedComponent(),
			$fact->getHandOverCallee(),
			$fact->getMutatingMethod(),
			$fact->isDirectMutation() ? RegistrationFact::VIA_DIRECT : RegistrationFact::VIA_INDIRECT,
		);
	}

	private function reKeyPassThrough(RegistrationFact $fact, string $class): RegistrationFact
	{
		if ($fact->getCallerClass() === $class && $fact->getCalleeClass() === $class) {
			return $fact;
		}

		return RegistrationFact::paramPassThrough(
			$class,
			$fact->getCallerMethod(),
			$fact->getCallerOrigin(),
			$class,
			$fact->getCalleeMethod(),
			$fact->getCalleeParamIdx(),
		);
	}

	/**
	 * Dedupes each key's contributors, orders them deterministically and lowers the facts to the array form the
	 * persisted blob serializes.
	 *
	 * @param array<string, list<array{file: string, fact: RegistrationFact}>> $buckets
	 * @return array<string, list<array{file: string, fact: array<string, mixed>}>>
	 */
	private function finalize(array $buckets): array
	{
		$finalized = [];
		foreach ($buckets as $key => $entries) {
			$byId = [];
			foreach ($entries as $entry) {
				$byId[$this->contributorId($entry)] = $entry;
			}

			ksort($byId);
			$lowered = [];
			foreach ($byId as $entry) {
				$lowered[] = ['file' => $entry['file'], 'fact' => $entry['fact']->toArray()];
			}

			$finalized[$key] = $lowered;
		}

		return $finalized;
	}

	/**
	 * @param array<string, list<array{file: string, fact: array<string, mixed>}>> $map
	 * @return array<string, list<array{file: string, fact: RegistrationFact}>>
	 */
	private function hydrate(array $map): array
	{
		$hydrated = [];
		foreach ($map as $key => $entries) {
			$out = [];
			foreach ($entries as $entry) {
				$out[] = ['file' => $entry['file'], 'fact' => RegistrationFact::fromArray($entry['fact'])];
			}

			$hydrated[$key] = $out;
		}

		return $hydrated;
	}

	/**
	 * @param array{file: string, fact: RegistrationFact} $entry
	 */
	private function contributorId(array $entry): string
	{
		return $entry['file'] . "\x1f" . $this->factIdentity($entry['fact']);
	}

	private function contentHash(string $file): string
	{
		$fileHash = $this->fileHashes->of($file);

		return $fileHash === '' ? sha1($file) : $fileHash;
	}

	private function factIdentity(RegistrationFact $fact): string
	{
		$parts = [];
		foreach ($fact->toArray() as $field => $value) {
			$parts[] = $field . '=' . (is_array($value) ? implode(',', $value) : (string) $value);
		}

		return implode('|', $parts);
	}

}
