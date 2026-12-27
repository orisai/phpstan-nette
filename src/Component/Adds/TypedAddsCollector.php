<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\AiLog;
use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Cache\Cache;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_keys;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function serialize;
use function strncmp;
use function strtolower;
use function substr;

/**
 * The facts of the analysed file that may give a reason, its declarations with the methods a judgement asks about, and
 * the sites of the facts kept; an empty array for a file that has none, so the end of the run knows it was analysed.
 *
 * @phpstan-type FileAdds array{string, string, list<list<list<string>>>, string}|array{}
 * @phpstan-type Extracted array{list<AddData>, list<Declaration>, list<list<list<string>>>, array<int, true>, References}
 * @phpstan-type InstanceFacts array{list<string>, array<string, list<string>>, list<array{string, string, list<string>|null, list<string>}>, array<string, array{list<string>, list<string>}>, list<array{string, string, int, list<string>, bool}>, list<string>}
 * @phpstan-import-type AddData from ComponentAdd
 * @phpstan-import-type References from ComponentAddExtractor
 * @phpstan-import-type Declaration from DeclaredHierarchy
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type Resolved from ComponentAdds
 * @phpstan-import-type SubclassProfile from ComponentAdds
 *
 * @implements Collector<FileNode, FileAdds>
 */
final class TypedAddsCollector implements Collector
{

	public const FORMAT_VERSION = 14;

	private const CACHE_KEY = 'orisai-nette-component-typed-facts-';

	private TypedAddSites $sites;

	private ComponentAdds $adds;

	private TestCode $testCode;

	private Cache $cache;

	private Parser $parser;

	private bool $enabled;

	private ?string $identity = null;

	private ?PhpVersion $phpVersion;

	private ?string $codeVersion;

	private ?PhpstanConfigSalt $configSalt;

	private FileHashes $fileHashes;

	private ?ReplacedBodies $models;

	/** @var array<string, true>|null */
	private ?array $replaced = null;

	private ?ComponentAdds $local = null;

	/** @var array<string, bool> */
	private array $verdicts = [];

	/** @var array<string, array{Resolved, array<string, Profile>}> */
	private array $resolutions = [];

	/** @var array<string, list<array{AddData, bool}>> */
	private array $traitFacts = [];

	public function __construct(
		TypedAddSites $sites,
		ComponentAdds $adds,
		TestCode $testCode,
		Cache $cache,
		Parser $parser,
		bool $enabled,
		?PhpVersion $phpVersion = null,
		?ReplacedBodies $models = null,
		?string $codeVersion = null,
		?PhpstanConfigSalt $configSalt = null,
		?FileHashes $fileHashes = null
	)
	{
		$this->models = $models;
		$this->sites = $sites;
		$this->adds = $adds;
		$this->testCode = $testCode;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->enabled = $enabled;
		$this->phpVersion = $phpVersion;
		$this->codeVersion = $codeVersion;
		$this->configSalt = $configSalt;
		$this->fileHashes = $fileHashes ?? new FileHashes();
	}

	private static function isOwn(ComponentAdd $add): bool
	{
		if ($add->getKind() !== ComponentAdd::ADD) {
			return false;
		}

		foreach ($add->getOrigins() as $origin) {
			if (ComponentAdd::root($origin) === 'this') {
				return true;
			}
		}

		return false;
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION . '|' . ComponentAddIndex::FORMAT_VERSION . '|'
			. ($this->codeVersion ?? ComponentTracingCodeVersion::get()) . '|'
			. ComponentAddIndex::runtime($this->phpVersion, $this->configSalt)
			. ($this->models === null ? '' : '|' . $this->models->digest());
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @return FileAdds|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled) {
			return null;
		}

		$file = $scope->getFile();
		$scope->trackValueDependency(ComponentAddsValueExtension::class, $file);
		if ($this->testCode->isExcluded($file)) {
			$this->sites->expect($file, []);

			return [];
		}

		$scope->trackValueDependency(ComponentAddsValueExtension::class, ComponentAddsValueExtension::PACKAGES);
		[$adds, $declarations, $sites, $widening, $references] = $this->extracted($file, $node);
		$local = $this->local ??= $this->adds->local();
		$declarations = $local->running($file, $declarations);
		$kept = [];
		$keptSites = [];
		$resolved = [];
		$profiles = [];
		$methods = [];
		$called = [];
		foreach ($adds as $at => $data) {
			$add = ComponentAdd::fromArray($file, $data);
			if (AiLog::skips('adds') && !self::isOwn($add)) {
				continue;
			}

			$key = serialize($data);
			if (!($this->verdicts[$key . isset($widening[$at])] ??= $local->mayGiveReason(
				$add,
				isset($widening[$at]),
			))) {
				continue;
			}

			if (!isset($this->resolutions[$key])) {
				$factProfiles = [];
				$this->resolutions[$key] = [$local->resolvedOf($add, $factProfiles), $factProfiles];
			}

			[$resolution, $factProfiles] = $this->resolutions[$key];
			if (ComponentAdds::reachesNoContainer($add, $resolution, $factProfiles)) {
				continue;
			}

			$kept[] = $data;
			$keptSites[] = $sites[$at];
			$resolved[] = $resolution;
			$profiles += $factProfiles;
			$callee = $add->getCallee();
			if (
				($callee[0] ?? '') === 'method'
				&& $resolution[5] !== null
				&& (isset($resolution[14]) || ComponentAdds::typedReceiverDecides($resolution[5]))
			) {
				foreach ($sites[$at] as $site) {
					foreach ($site as $siteKey) {
						if ($siteKey[0] === 'c' || $siteKey[0] === 's') {
							$methods[substr($siteKey, 1)][] = $callee[1];
						}
					}
				}
			}

			if ($add->getClass() !== null && ($callee[0] ?? '') === 'method' && ($callee[2] ?? '') === 'this') {
				$called[strtolower($add->getClass())][] = strtolower($callee[1]);
			} elseif ($add->getClass() !== null && ($callee[0] ?? '') === 'static') {
				$called[strtolower($add->getClass())][] = strtolower($callee[2]);
			}
		}

		foreach ($local->bodiesRead() as $bodyFile) {
			$scope->trackValueDependency(ComponentTreeValueExtension::class, $bodyFile);
		}

		$this->sites->expect($file, $keptSites, $methods, array_keys($profiles));
		$instances = $this->instanceFacts($adds, $declarations, $references, $local);
		if ($kept === [] && $declarations === [] && $instances === null) {
			return [];
		}

		$subclasses = [];
		$traits = [];
		$fluent = [];
		foreach ($declarations as [$kind, $name]) {
			if ($kind !== DeclaredHierarchy::CLASS_) {
				continue;
			}

			$aliases = $local->aliasDependency($name);
			if ($aliases !== null) {
				// @phpstan-ignore argument.type (a class-string of Finality::aliasDependency())
				$scope->trackValueDependency($aliases[0], $aliases[1]);
			}

			$subclass = $local->subclassProfile($name);
			if ($subclass !== null) {
				$subclasses[$name] = $subclass;
			}

			$overrides = $local->fluentOverridesOf($name);
			if ($overrides !== null) {
				$fluent[$name] = $overrides;
			}

			$factsOf = fn (string $traitFile): array => $this->traitFacts($traitFile);
			foreach ($local->traitResolutions($name, $factsOf, $profiles) as $traitFile => $traitFacts) {
				$traits[$traitFile] = ($traits[$traitFile] ?? []) + $traitFacts;
			}
		}

		foreach ($declarations as $index => $declaration) {
			$methods = [];
			foreach ($declaration[4] as $method) {
				if (
					strncmp($method, 'createcomponent', 15) === 0
					|| $method === 'getcomponent'
					|| $method === 'offsetget'
					|| in_array($method, $called[strtolower($declaration[1])] ?? [], true)
				) {
					$methods[] = $method;
				}
			}

			$declarations[$index][4] = $methods;
		}

		$facts = $kept === [] ? '' : ComponentAddIndex::encode($kept);
		$packed = [$resolved, $profiles, $subclasses];
		if ($traits !== []) {
			$packed[3] = $traits;
		}

		if ($fluent !== []) {
			$packed[4] = $fluent;
		}

		if ($instances !== null) {
			$packed[5] = $instances;
		}

		return [
			$facts,
			self::encodeDeclarations($declarations),
			$keptSites,
			Packed::pack($packed),
		];
	}

	/**
	 * @param list<AddData> $adds
	 * @param list<Declaration> $declarations
	 * @param References $references
	 * @return InstanceFacts|null what Instances needs of the file: the methods it names otherwise than by a call, those
	 *   it calls on `$this` by the calling class, the markers with the classes their receivers may be, the methods of its
	 *   classes only a call the analysis sees can enter, the instances its calls of methods hand, and the methods it
	 *   calls on other receivers; null where it has none of them
	 */
	private function instanceFacts(array $adds, array $declarations, array $references, ComponentAdds $local): ?array
	{
		[$named, $onThis, $markers, $visible] = $references;
		$resolvedMarkers = [];
		foreach ($markers as [$key, $kind, $origins, $class]) {
			$classes = $local->markerClasses($origins, $class);
			if ($classes !== null && $classes[0] === []) {
				continue;
			}

			$resolvedMarkers[] = [$key, $kind, $classes === null ? null : $classes[0], $classes === null ? [] : $classes[1]];
		}

		$methods = [];
		foreach ($declarations as [$kind, $name]) {
			if ($kind === DeclaredHierarchy::CLASS_) {
				$entries = $local->methodEntries($name);
				if ($entries !== null) {
					$methods[strtolower($name)] = $entries;
				}
			}
		}

		$hands = [];
		foreach ($adds as $data) {
			$hand = Instances::handOf(ComponentAdd::fromArray('', $data));
			if ($hand !== null && !in_array($hand, $hands, true)) {
				$hands[] = $hand;
			}
		}

		$calls = [];
		foreach ($onThis as $class => $names) {
			$calls[$class] = array_keys($names);
		}

		if (
			$named === []
			&& $calls === []
			&& $resolvedMarkers === []
			&& $methods === []
			&& $hands === []
			&& $visible === []
		) {
			return null;
		}

		return [array_keys($named), $calls, $resolvedMarkers, $methods, $hands, array_keys($visible)];
	}

	/**
	 * The declarations as one string, a line each.
	 *
	 * @param list<Declaration> $declarations
	 */
	public static function encodeDeclarations(array $declarations): string
	{
		$lines = [];
		foreach ($declarations as [$kind, $name, $supertypes, $traits, $methods]) {
			$lines[] = $kind[0] . "\t" . $name . "\t" . implode(',', $supertypes) . "\t" . implode(',', $traits) . "\t"
				. implode(',', $methods);
		}

		return implode("\n", $lines);
	}

	/**
	 * @return list<Declaration>
	 */
	public static function decodeDeclarations(string $encoded): array
	{
		$declarations = [];
		foreach ($encoded === '' ? [] : explode("\n", $encoded) as $line) {
			[$kind, $name, $supertypes, $traits, $methods] = explode("\t", $line);
			$declarations[] = [
				$kind === 'c' ? DeclaredHierarchy::CLASS_ : ($kind === 'i' ? DeclaredHierarchy::INTERFACE_ : DeclaredHierarchy::TRAIT_),
				$name,
				$supertypes === '' ? [] : explode(',', $supertypes),
				$traits === '' ? [] : explode(',', $traits),
				$methods === '' ? [] : explode(',', $methods),
			];
		}

		return $declarations;
	}

	/**
	 * @return list<array{AddData, bool}> the facts of a trait's file a class of the analysed file uses, with whether each
	 *   may widen, read as the trait's own worker reads them
	 */
	private function traitFacts(string $file): array
	{
		if (!isset($this->traitFacts[$file])) {
			$facts = [];
			if (strncmp($file, 'phar://', 7) !== 0 && is_file($file)) {
				[$adds, , , $widening] = $this->extracted($file, null);
				foreach ($adds as $at => $data) {
					$facts[] = [$data, isset($widening[$at])];
				}
			}

			$this->traitFacts[$file] = $facts;
		}

		return $this->traitFacts[$file];
	}

	/**
	 * @return array<string, true>
	 */
	private function replaced(): array
	{
		return $this->replaced ??= $this->models === null ? [] : $this->models->replaced();
	}

	/**
	 * @return array<Node>
	 */
	private function parsed(string $file): array
	{
		try {
			return $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) { // @codeCoverageIgnore a trait file changed or unparsable after its reflection was read
			return []; // @codeCoverageIgnore a trait file changed or unparsable after its reflection was read
		}
	}

	/**
	 * @return Extracted
	 */
	private function extracted(string $file, ?FileNode $node): array
	{
		$hash = substr($file, -4) === '.php' ? $this->fileHashes->of($file) : '';
		if ($hash === '') {
			return (new ComponentAddExtractor($this->replaced()))->extract(
				$node === null ? $this->parsed($file) : $node->getNodes(),
				true,
			);
		}

		$key = self::CACHE_KEY . $file;
		$variable = $this->identity() . '|' . $hash;
		/** @var array{string, list<Declaration>, list<list<list<string>>>, array<int, true>, References}|null $cached */
		$cached = $this->cache->load($key, $variable);
		if (is_array($cached)) {
			return [
				$cached[0] === '' ? [] : ComponentAddIndex::decode($cached[0]),
				$cached[1],
				$cached[2],
				$cached[3],
				$cached[4],
			];
		}

		$extracted = (new ComponentAddExtractor($this->replaced()))->extract(
			$node === null ? $this->parsed($file) : $node->getNodes(),
			true,
		);
		$this->cache->save($key, $variable, [
			$extracted[0] === [] ? '' : ComponentAddIndex::encode($extracted[0]),
			$extracted[1],
			$extracted[2],
			$extracted[3],
			$extracted[4],
		]);

		return $extracted;
	}

}
