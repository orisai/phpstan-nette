<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_keys;
use function array_map;

final class FileFactIndex
{

	private const NODE_ID = 'registration-facts';

	private FormShapeCache $cache;

	private Parser $parser;

	private RegistrationRecognizer $recognizer;

	private ?PhpVersion $phpVersion;

	private int $extracted = 0;

	public function __construct(
		FormShapeCache $cache,
		Parser $parser,
		RegistrationRecognizer $recognizer,
		?PhpVersion $phpVersion = null
	)
	{
		$this->cache = $cache;
		$this->parser = $parser;
		$this->recognizer = $recognizer;
		// Null only in direct unit construction, which never shares a cache directory across PHP versions.
		$this->phpVersion = $phpVersion;
	}

	/**
	 * How many files' facts this process extracted rather than read from the store.
	 */
	public function getExtracted(): int
	{
		return $this->extracted;
	}

	/**
	 * Every config-borne input that changes what extractFacts() yields from unchanged bytes (the parser's PHP version);
	 * it salts both the per-file fact entries and RegistrationIndex's fold manifest.
	 */
	public function configIdentity(): string
	{
		return $this->phpVersion === null ? '' : 'phpVersion:' . $this->phpVersion->getVersionId();
	}

	/**
	 * @return list<RegistrationFact>
	 */
	public function factsFor(string $file, string $contentHash): array
	{
		/**
		 * @return list<array<string, mixed>>
		 */
		$compute = fn (): array => array_map(
			static fn (RegistrationFact $fact): array => $fact->toArray(),
			$this->extractFacts($file),
		);

		// Facts are content-addressed, so their dependencies are detached: a replay would make the enclosing frame
		// depend on every file of the fold.
		$recorder = $this->cache->recorder();
		$saved = $recorder->detachFrames();

		try {
			$stored = $this->cache->remember($contentHash, self::NODE_ID . '|' . $this->configIdentity(), $compute);
		} finally {
			$recorder->restoreFrames($saved);
		}

		return array_map(
			static fn (array $data): RegistrationFact => RegistrationFact::fromArray($data),
			$stored,
		);
	}

	/**
	 * @return list<RegistrationFact>
	 */
	private function extractFacts(string $file): array
	{
		$this->extracted++;
		$ast = $this->parseFile($file);

		$functions = [];
		$classLikes = [];
		foreach ((new NodeFinder())->find(
			$ast,
			static fn (Node $node): bool => $node instanceof Function_ || $node instanceof Class_ || $node instanceof Trait_,
		) as $node) {
			if ($node instanceof Function_) {
				$functions[] = $node;
			} elseif ($node instanceof Class_ || $node instanceof Trait_) {
				$classLikes[] = $node;
			}
		}

		$facts = [];
		// A hand-over to a free function needs the function's param facts too.
		foreach ($functions as $function) {
			foreach ($this->recognizer->freeFunctionParamMutations($function) as $fact) {
				$facts[] = $fact;
			}
		}

		foreach ($classLikes as $classLike) {
			$className = DeclaredNames::ofClass($classLike);
			if ($className === null) {
				continue;
			}

			foreach ($classLike->getTraitUses() as $traitUseStmt) {
				foreach ($traitUseStmt->traits as $trait) {
					$facts[] = RegistrationFact::traitUse($className, $trait->toString());
				}
			}

			// `$this->onReload(...)` invokes a property, not a method; the recognizer tells the two apart by this set.
			$dispatchProperties = [];
			foreach ($classLike->getProperties() as $property) {
				foreach ($property->props as $prop) {
					$dispatchProperties[$prop->name->toString()] = true;
				}
			}

			foreach ($classLike->getMethods() as $method) {
				foreach (array_keys($this->recognizer->returnedVariableNames($method)) as $returnedVarName) {
					foreach ($this->recognizer->eventRegistrations($method, $className, $returnedVarName) as $fact) {
						$facts[] = $fact;
					}
				}

				foreach ($this->recognizer->arrayCallableRegistrations($method, $className) as $fact) {
					$facts[] = $fact;
				}

				foreach ($this->recognizer->passThroughEdges($method, $className) as $fact) {
					$facts[] = $fact;
				}

				foreach ($this->recognizer->componentMutations($method, $className, $dispatchProperties) as $fact) {
					$facts[] = $fact;
				}

				foreach ($this->recognizer->paramMutations($method, $className) as $fact) {
					$facts[] = $fact;
				}
			}
		}

		return $facts;
	}

	/**
	 * @return array<Node>
	 */
	private function parseFile(string $file): array
	{
		// PHPStan does not analyse a file this parser cannot parse either, so dropping its facts only widens an answer.
		try {
			return $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) {
			return [];
		}
	}

}
