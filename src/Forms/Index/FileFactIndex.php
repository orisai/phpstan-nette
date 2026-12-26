<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_keys;
use function array_map;
use function assert;
use function lcfirst;
use function stripos;
use function strlen;
use function substr;

final class FileFactIndex
{

	private const NODE_ID = 'registration-facts';

	private const FACTORY = 'createComponent';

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
		return array_map(
			static fn (array $data): RegistrationFact => RegistrationFact::fromArray($data),
			$this->entry($file, $contentHash)['facts'],
		);
	}

	/**
	 * The classes the file names in a `new`, a static call, a constant or property fetch or an `instanceof`.
	 *
	 * @return list<string>
	 */
	public function classesNamedIn(string $file, string $contentHash): array
	{
		return $this->entry($file, $contentHash)['classes'];
	}

	/**
	 * @return array{facts: list<array<string, mixed>>, classes: list<string>}
	 */
	private function entry(string $file, string $contentHash): array
	{
		// Facts are content-addressed, so their dependencies are detached: a replay would make the enclosing frame
		// depend on every file of the fold.
		$recorder = $this->cache->recorder();
		$saved = $recorder->detachFrames();

		try {
			return $this->cache->remember(
				$contentHash,
				self::NODE_ID . '|' . $this->configIdentity(),
				function () use ($file): array {
					$this->extracted++;
					$ast = $this->parseFile($file);

					return [
						'facts' => array_map(
							static fn (RegistrationFact $fact): array => $fact->toArray(),
							$this->extractFacts($ast),
						),
						'classes' => self::extractClasses($ast),
					];
				},
			);
		} finally {
			$recorder->restoreFrames($saved);
		}
	}

	/**
	 * @param array<Node> $ast
	 * @return list<string>
	 */
	private static function extractClasses(array $ast): array
	{
		$names = [];
		foreach ((new NodeFinder())->find(
			$ast,
			static fn (Node $node): bool => $node instanceof New_
				|| $node instanceof StaticCall
				|| $node instanceof ClassConstFetch
				|| $node instanceof StaticPropertyFetch
				|| $node instanceof Instanceof_,
		) as $node) {
			assert(
				$node instanceof New_
				|| $node instanceof StaticCall
				|| $node instanceof ClassConstFetch
				|| $node instanceof StaticPropertyFetch
				|| $node instanceof Instanceof_,
			);
			if ($node->class instanceof Name && !$node->class->isSpecialClassName()) {
				$names[$node->class->toString()] = true;
			}
		}

		return array_map('strval', array_keys($names));
	}

	/**
	 * @param array<Node> $ast
	 * @return list<RegistrationFact>
	 */
	private function extractFacts(array $ast): array
	{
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
				$methodName = $method->name->toString();
				$component = substr($methodName, strlen(self::FACTORY));
				if ($component !== '' && stripos($methodName, self::FACTORY) === 0) {
					$facts[] = RegistrationFact::componentFactory(
						$className,
						lcfirst($component),
						$classLike instanceof Class_ && $classLike->isAbstract(),
					);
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
