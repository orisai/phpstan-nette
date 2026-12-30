<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\CompileException;
use Latte\Compiler\Node;
use Latte\Compiler\Nodes\Php\Expression\CastNode;
use Latte\Compiler\Nodes\Php\Expression\FunctionCallNode;
use Latte\Compiler\Nodes\Php\NameNode;
use Latte\Compiler\NodeTraverser;
use Latte\Engine;
use Latte\Essential\Filters;
use Latte\Essential\TranslatorExtension;
use Latte\Extension;
use Latte\Feature;
use LogicException;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Nette\Bridges\CacheLatte\CacheExtension;
use Nette\Bridges\FormsLatte\FormsExtension;
use Nette\Caching\Storages\DevNullStorage;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Compile\CompileResult;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Compile\EngineMessage;
use OriPhpstan\Nette\Latte\Compile\VendorCompileFailure;
use OriPhpstan\Nette\Latte\Compile\VendorErrorContainment;
use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\DefaultCallables;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use ReflectionProperty;
use Throwable;
use function array_merge;
use function array_shift;
use function class_exists;
use function get_class;
use function get_object_vars;
use function interface_exists;
use function is_a;
use function ksort;
use function preg_match;
use function preg_quote;
use function sort;
use function str_replace;
use function strncmp;
use function strpos;
use function substr;
use function version_compare;
use const E_USER_DEPRECATED;
use const E_USER_WARNING;
use const SORT_STRING;

/**
 * Compiles like Engine::compile(), over the harvested engine's extensions and features or a fixed extension set,
 * with AnalysisExtension last; unknown tags and attributes are claimed as passthrough and retried.
 */
final class Latte3Compiler
{

	private const MAX_UNKNOWN_TAG_RETRIES = 20;

	private const FIXED_SET_SALT = 'fixed-set';

	/** Latte 3.0 only; 3.1 has no FunctionCallableNode. */
	private const FUNCTION_CALLABLE_NODE = 'Latte\\Compiler\\Nodes\\Php\\Expression\\FunctionCallableNode';

	/** Latte 3.1 only, whose nodes tell their own precedence; 3.0 looks it up by the class of the node. */
	private const OPERATOR_NODE = 'Latte\\Compiler\\Nodes\\Php\\OperatorNode';

	private const FUNCTION_CASE_MISMATCH_PATTERN = "~^Case mismatch on function name '([^']+)', correct name is '([^']+)'\\.$~";

	/**
	 * Latte 2 core and bridge tags Latte 3 dropped ({ifCurrent} only with nette/application 3.3), whose "Unexpected
	 * tag" is a migration error, never a custom tag.
	 */
	private const LATTE2_ONLY_TAGS = [
		'includeblock' => true,
		'ifCurrent' => true,
		'status' => true,
		'use' => true,
	];

	/** Tags only a paired parser asks for; no extension registers them on their own. */
	private const INTERMEDIATE_TAGS = [
		'else' => true,
		'elseif' => true,
		'elseifset' => true,
		'case' => true,
	];

	private ?CustomsHarvester $harvester;

	public function __construct(?CustomsHarvester $harvester = null)
	{
		$this->harvester = $harvester;
	}

	/**
	 * What the compile engine depends on beyond the source: the harvested extensions, functions and features, or the
	 * fixed set, whose CacheExtension depends on nette/caching being installed.
	 */
	public function engineSalt(): string
	{
		$harvested = $this->harvested();

		if ($harvested->isExtensionHarvest()) {
			return $harvested->getSaltHash();
		}

		return self::FIXED_SET_SALT . (class_exists(CacheExtension::class) ? '|cache' : '');
	}

	public function parse(string $source): ParsedTemplate
	{
		$diagnostics = [];
		$claimedNames = [];
		$passthroughTags = [];
		$passthroughAttributes = [];

		for ($attempt = 0; $attempt <= self::MAX_UNKNOWN_TAG_RETRIES; $attempt++) {
			$typeCapture = new TypeCapturingParsers();
			$recorder = new TagRecorder();
			$engine = $this->createEngine($typeCapture, $recorder, $passthroughTags, $passthroughAttributes);
			$deprecations = [];

			try {
				$node = VendorErrorContainment::run(
					static fn () => $engine->parse($source),
					static function (int $severity, string $message) use (&$deprecations): void {
						if ($severity === E_USER_DEPRECATED) {
							$deprecations[] = new Diagnostic(
								'orisai.nette.latte.deprecated',
								EngineMessage::withoutPosition($message),
								EngineMessage::lineOf($message),
							);
						}
					},
				);

				$line = 1;
				try {
					$functionCallLines = self::prepareTree($node, $line);
				} catch (Throwable $e) {
					return ParsedTemplate::failed(new Diagnostic(
						'orisai.nette.latte.parseError',
						VendorCompileFailure::message($e),
						$line,
					));
				}

				return ParsedTemplate::parsed(
					$engine,
					$node,
					$typeCapture->getCaptured(),
					$recorder,
					array_merge($diagnostics, $deprecations),
					$functionCallLines,
				);
			} catch (CompileException $e) {
				$line = $e->position !== null ? $e->position->line : 1;
				$message = $e->getMessage();

				if (
					preg_match(
						'~^Unexpected /\} in tag \{([\w:.-]+)~',
						$message,
						$m,
					) === 1
					&& isset($passthroughTags[$m[1]])
				) {
					$passthroughTags[$m[1]] = true;

					continue;
				}

				$unknown = $this->matchUnknown($message, $engine);
				if ($unknown === null) {
					return ParsedTemplate::failed(new Diagnostic(
						'orisai.nette.latte.parseError',
						EngineMessage::withoutPosition($message),
						$line,
					));
				}

				[$name, $isAttribute] = $unknown;
				if ($isAttribute) {
					$passthroughAttributes[$name] = true;
				} else {
					$passthroughTags[$name] = $this->hasClosingTag($source, $name);
				}

				if (!isset($claimedNames[$name])) {
					$claimedNames[$name] = true;
					$diagnostics[] = new Diagnostic(
						'orisai.nette.latte.unknownMacro',
						"Unknown Latte macro or attribute '$name'.",
						$line,
					);
				}
			} catch (Throwable $e) {
				return ParsedTemplate::failed(new Diagnostic(
					'orisai.nette.latte.parseError',
					VendorCompileFailure::message($e),
					$recorder->lastTagLine() ?? 1,
				));
			}
		}

		return ParsedTemplate::failed(new Diagnostic('orisai.nette.latte.parseError', 'Too many unknown macros.', 1));
	}

	public function generate(ParsedTemplate $parsed, string $className, string $templateName): CompileResult
	{
		$failure = $parsed->getFailure();
		if ($failure !== null) {
			return CompileResult::failure($className, $failure);
		}

		$engine = $parsed->getEngine();
		$node = $parsed->getNode();
		$recorder = $parsed->getRecorder();
		if ($engine === null || $node === null || $recorder === null) {
			// @codeCoverageIgnoreStart a template parsed without a failure carries them
			throw new LogicException(
				'A parsed template carries its engine, node and recorder.',
			);
			// @codeCoverageIgnoreEnd
		}

		$deprecations = [];
		$functionCallLines = $parsed->getFunctionCallLines();

		try {
			$code = VendorErrorContainment::run(
				static function () use ($engine, $node, $templateName): string {
					$engine->applyPasses($node);

					return $engine->generate($node, $templateName);
				},
				static function (int $severity, string $message) use (&$deprecations, &$functionCallLines): void {
					if ($severity === E_USER_DEPRECATED) {
						$deprecations[] = new Diagnostic(
							'orisai.nette.latte.deprecated',
							EngineMessage::withoutPosition($message),
							EngineMessage::lineOf($message),
						);
					} elseif (
						$severity === E_USER_WARNING
						&& preg_match(self::FUNCTION_CASE_MISMATCH_PATTERN, $message, $m) === 1
					) {
						$deprecations[] = new Diagnostic(
							'orisai.nette.latte.functionCaseMismatch',
							"Latte function '$m[1]' differs in case from the registered '$m[2]'.",
							isset($functionCallLines[$m[1]]) && $functionCallLines[$m[1]] !== []
								? array_shift($functionCallLines[$m[1]])
								: 1,
							'Latte 3.0 resolves it with a warning, Latte 3.1 does not resolve it.',
						);
					}
				},
			);
		} catch (CompileException $e) {
			return CompileResult::failure(
				$className,
				new Diagnostic(
					'orisai.nette.latte.parseError',
					EngineMessage::withoutPosition($e->getMessage()),
					$e->position !== null ? $e->position->line : 1,
				),
			);
		} catch (Throwable $e) {
			return CompileResult::failure(
				$className,
				new Diagnostic('orisai.nette.latte.parseError', VendorCompileFailure::message($e), 1),
			);
		}

		// Engine::generate() names the class by its configuration hash; the analysis needs the caller's name.
		$hashedClass = $engine->getTemplateClass($templateName);
		if (strpos($code, $hashedClass) === false) {
			// @codeCoverageIgnoreStart Engine::generate() declares the class it names
			throw new LogicException(
				"Generated code does not declare the expected class $hashedClass.",
			);
			// @codeCoverageIgnoreEnd
		}

		return CompileResult::success(
			str_replace($hashedClass, $className, $code),
			$className,
			array_merge($parsed->getDiagnostics(), $deprecations),
			self::tagUses($engine, $recorder),
		);
	}

	/**
	 * @return array<string, list<int>>
	 */
	private static function tagUses(Engine $engine, TagRecorder $recorder): array
	{
		$core = [];
		foreach ((new Engine())->getExtensions() as $extension) {
			foreach ($extension->getTags() as $name => $_) {
				$core[self::bareTagName($name)] = true;
			}
		}

		$configured = [];
		foreach ($engine->getExtensions() as $extension) {
			if ($extension instanceof AnalysisExtension) {
				continue;
			}

			foreach ($extension->getTags() as $name => $_) {
				$configured[self::bareTagName($name)] = true;
			}
		}

		$uses = [];
		foreach ($recorder->getUsed() as [$name, $line]) {
			if (isset($core[$name]) || !isset($configured[$name])) {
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

	private static function bareTagName(string $name): string
	{
		return strncmp($name, 'n:', 2) === 0 ? substr($name, 2) : $name;
	}

	/**
	 * The stock filters and functions of the fixed set, with Helpers standing in for the callables of no static
	 * target: CoreExtension's inline lambdas and those UIExtension registers only with a presenter.
	 */
	public function defaultCallables(): DefaultCallables
	{
		$engine = $this->createFixedEngine();
		$application = NetteInstalledVersions::get()->getVersion('nette/application');

		return new DefaultCallables(
			$engine->getFilters() + ($application !== null && version_compare($application, '3.2.0', '>=')
				? ['absoluteUrl' => [Helpers::class, 'absoluteUrl']]
				: []),
			$engine->getFunctions() + [
				'isLinkCurrent' => [Helpers::class, 'presenterIsLinkCurrent'],
				'isModuleCurrent' => [Helpers::class, 'presenterIsModuleCurrent'],
			],
			[
				'limit' => [Helpers::class, 'limit'],
				'capitalize' => [Filters::class, 'capitalize'],
				'firstlower' => [Filters::class, 'firstLower'],
				'firstupper' => [Filters::class, 'firstUpper'],
				'lower' => [Filters::class, 'lower'],
				'upper' => [Filters::class, 'upper'],
				'webalize' => [Strings::class, 'webalize'],
			],
			['hasblock' => [Helpers::class, 'hasBlock'], 'hastemplate' => [Helpers::class, 'hasTemplate']],
		);
	}

	/**
	 * Engine's own defaults plus the nette bridges the DI extension would add and the translator tags Latte 2 had in
	 * its core, with strict types off.
	 */
	private function createFixedEngine(): Engine
	{
		$engine = new Engine();
		$engine->setFeature(Feature::StrictTypes, false);
		$engine->addExtension(new UIExtension(null));
		$engine->addExtension(new FormsExtension());
		if (class_exists(CacheExtension::class)) {
			$engine->addExtension(new CacheExtension(new DevNullStorage()));
		}

		$engine->addExtension(new TranslatorExtension(null));

		return $engine;
	}

	/**
	 * A fresh engine with the harvested extensions in the project's order, the functions added to the project engine
	 * directly and the features as the engine stores them, whose key format differs between 3.0 and 3.1.
	 */
	private function createHarvestedEngine(HarvestedCustoms $harvested): Engine
	{
		$engine = new Engine();

		$ownClasses = [];
		foreach ($engine->getExtensions() as $extension) {
			$ownClasses[get_class($extension)] = true;
		}

		foreach ($harvested->getExtensions() as $extension) {
			if (!$extension instanceof Extension) {
				continue; // @codeCoverageIgnore the Latte 3 engine reader harvests Extension instances
			}

			$class = get_class($extension);
			if (isset($ownClasses[$class])) {
				unset($ownClasses[$class]);

				continue;
			}

			$engine->addExtension($extension);
		}

		$registered = $engine->getFunctions();
		foreach ($harvested->getFunctions() as $name => $function) {
			if (!isset($registered[$name])) {
				$engine->addFunction($name, $function);
			}
		}

		$features = new ReflectionProperty(Engine::class, 'features');
		$features->setAccessible(true);
		$features->setValue($engine, $harvested->getFeatures());

		$settings = $harvested->getEngineSettings();
		if (isset($settings['contentType'])) {
			$engine->setContentType($settings['contentType']);
		}

		if (isset($settings['syntax'])) {
			$engine->setSyntax($settings['syntax']);
		}

		return $engine;
	}

	/**
	 * An engine with the analysis extension added last with the effective tag map of everything before it, so
	 * TagRecorder wraps the parser Latte itself would dispatch to.
	 *
	 * @param array<string, bool> $passthroughTags
	 * @param array<string, true> $passthroughAttributes
	 */
	private function createEngine(
		TypeCapturingParsers $typeCapture,
		TagRecorder $recorder,
		array $passthroughTags,
		array $passthroughAttributes
	): Engine
	{
		$harvested = $this->harvested();
		$engine = $harvested->isExtensionHarvest()
			? $this->createHarvestedEngine($harvested)
			: $this->createFixedEngine();

		$baseTags = [];
		foreach ($engine->getExtensions() as $extension) {
			foreach ($extension->getTags() as $name => $parser) {
				$baseTags[$name] = $parser;
			}
		}

		$engine->addExtension(
			new AnalysisExtension($typeCapture, $passthroughTags, $passthroughAttributes, $baseTags, $recorder),
		);

		return $engine;
	}

	private function harvested(): HarvestedCustoms
	{
		return $this->harvester !== null ? $this->harvester->harvest() : HarvestedCustoms::empty();
	}

	/**
	 * @return array{string, bool}|null the unknown name and whether it is an attribute; null for a known tag or
	 *     attribute reported as misplaced and for an unescaped brace in a <script> or <style>
	 */
	private function matchUnknown(string $message, Engine $engine): ?array
	{
		if (strpos($message, '(in JavaScript or CSS') !== false) {
			return null;
		}

		if (preg_match('~^Unexpected tag \{([\w:.-]+)~', $message, $m) === 1) {
			$isAttribute = false;
		} elseif (preg_match('~^Unexpected attribute n:(?:inner-|tag-)?([\w:.-]+)~', $message, $m) === 1) {
			$isAttribute = true;
		} else {
			return null;
		}

		$name = $m[1];
		if (isset(self::LATTE2_ONLY_TAGS[$name]) || isset(self::INTERMEDIATE_TAGS[$name])) {
			return null;
		}

		foreach ($engine->getExtensions() as $extension) {
			if ($extension instanceof AnalysisExtension) {
				continue;
			}

			$tags = $extension->getTags();
			if (isset($tags[$name]) || isset($tags['n:' . $name])) {
				return null;
			}
		}

		return [$name, $isAttribute];
	}

	/**
	 * Whether the source holds a closing tag of the name, its own or {/}, which makes its passthrough paired as Latte
	 * 2's AUTO_CLOSE one; textual, so a closing tag in a comment or a string counts.
	 */
	private function hasClosingTag(string $source, string $name): bool
	{
		return preg_match('~\{/(?:' . preg_quote($name, '~') . ')?\s*\}~', $source) === 1;
	}

	/**
	 * Marks the casts the template writes and reads its function calls. The whole tree is traversed, so one Latte cannot
	 * traverse throws here.
	 *
	 * @param int $line set to the line of the last node entered
	 * @return array<string, list<int>> name as written => lines of every function call and first-class callable, in
	 *     traversal order, the order Latte 3.0's customFunctionsPass warns of a case mismatch without a line
	 */
	private static function prepareTree(Node $node, int &$line): array
	{
		$lines = [];
		$marksCasts = interface_exists(self::OPERATOR_NODE);
		(new NodeTraverser())->traverse($node, static function (Node $node) use (&$lines, &$line, $marksCasts): ?Node {
			$position = $node->position;
			$line = $position !== null ? $position->line : $line;
			if ($node instanceof CastNode) {
				return $marksCasts ? WrittenCastNode::of($node) : null;
			}

			if ($node instanceof FunctionCallNode) {
				$name = $node->name;
			} elseif (is_a($node, self::FUNCTION_CALLABLE_NODE)) {
				$name = get_object_vars($node)['name'] ?? null;
			} else {
				return null;
			}

			if ($name instanceof NameNode && $position !== null) {
				$lines[(string) $name][] = $position->line;
			}

			return null;
		});

		return $lines;
	}

}
