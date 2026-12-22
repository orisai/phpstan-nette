<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use Nette\Application\UI\Template;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\Support\TokenFactsStore;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function array_pop;
use function array_values;
use function ksort;
use function serialize;
use function sha1;
use function sort;
use function sprintf;
use function strtolower;
use const SORT_STRING;

/**
 * Reads first-party files for the variables they write on another object's template, given to each renderer class the
 * object may be: the class of the value written through or a subclass, and to any for a value of no known class.
 *
 * @phpstan-import-type OpenRender from DiscoveryFact
 */
final class OutsideTemplateWriteIndex
{

	private const FORMAT_VERSION = 3;

	private OutsideTemplateWrites $store;

	private TokenFactsStore $tokenFacts;

	private Parser $parser;

	private TestCode $testCode;

	private LatteUniverse $universe;

	private OpenQuestions $questions;

	private ReflectionProvider $reflectionProvider;

	private UseClassResolver $useClasses;

	/** @var array<string, FileUses> */
	private array $uses = [];

	public function __construct(
		OutsideTemplateWrites $store,
		ReflectionProvider $reflectionProvider,
		TokenFactsStore $tokenFacts,
		Parser $parser,
		TestCode $testCode,
		LatteUniverse $universe,
		OpenQuestions $questions
	)
	{
		$this->store = $store;
		$this->tokenFacts = $tokenFacts;
		$this->parser = $parser;
		$this->testCode = $testCode;
		$this->universe = $universe;
		$this->questions = $questions;
		$this->reflectionProvider = $reflectionProvider;
		$this->useClasses = new UseClassResolver($reflectionProvider);
	}

	/**
	 * @param list<string> $files
	 * @param list<string> $renderers the render-side classes of the build
	 * @param list<OpenRender> $openRenders the renders of a file the analysis does not know
	 */
	public function build(array $files, array $renderers, array $openRenders): void
	{
		sort($files, SORT_STRING);
		sort($renderers, SORT_STRING);
		$digests = [];
		foreach ($files as $file) {
			$digests[$file] = [$this->tokenFacts->digestOf($file), $this->testCode->isExcluded($file)];
		}

		$key = sha1(serialize([self::FORMAT_VERSION, LatteCodeVersion::get(), $digests, $renderers, $openRenders]));
		if ($this->store->key() === $key) {
			return;
		}

		$this->questions->computing('outside template writes');
		$byOwner = [];
		$handedOn = [];
		foreach ($files as $file) {
			if (!$this->tokenFacts->mentions($file, 'template') && !$this->tokenFacts->mentions($file, 'gettemplate')) {
				continue;
			}

			$uses = $this->usesOf($file);
			if ($uses === null) {
				continue;
			}

			$site = $this->universe->relativePath($file);
			foreach ($uses->templateWrites() as $write) {
				foreach ($this->known($write['owners']) as $owner) {
					foreach ($write['names'] as $name) {
						$byOwner[$owner][$name] ??= sprintf('%s:%d', $site, $write['line']);
					}
				}
			}

			foreach ($uses->templatesHandedOn() as $handed) {
				foreach ($this->known($handed['owners']) as $owner) {
					$handedOn[$handed['callee']][$owner] = true;
				}
			}
		}

		ksort($handedOn, SORT_STRING);
		foreach ($handedOn as $callee => $owners) {
			foreach ($this->writesOf($callee, $files) as $name => $site) {
				foreach (array_keys($owners) as $owner) {
					$byOwner[$owner][$name] ??= $site;
				}
			}
		}

		$anywhere = [];
		$openRender = null;
		foreach ($openRenders as $render) {
			$openRender ??= $render['by'];
			foreach ($render['variables'] as $variable) {
				$anywhere[$variable] ??= 'it is assigned when ' . $render['by'];
			}
		}

		foreach ($byOwner[FileUses::UNKNOWN] ?? [] as $variable => $site) {
			$anywhere[$variable] ??= sprintf(
				'it is assigned on a template of an object of no known class in %s, outside the render paths the analysis'
					. ' follows',
				$site,
			);
		}

		unset($byOwner[FileUses::UNKNOWN]);
		ksort($anywhere, SORT_STRING);
		$this->uses = [];
		$this->store->replace(
			$key,
			$byOwner === [] ? [] : $this->byRenderer($byOwner, $renderers),
			$anywhere,
			$openRender,
		);
	}

	/**
	 * The classes of an object, `?` for each that is not found (`mixed`, a type parameter of a PHPDoc).
	 *
	 * @param list<string> $owners
	 * @return list<string>
	 */
	private function known(array $owners): array
	{
		$known = [];
		foreach ($this->useClasses->resolved($owners) as $owner) {
			$known[] = $this->reflectionProvider->hasClass($owner) ? $owner : FileUses::UNKNOWN;
		}

		return $known;
	}

	/**
	 * What the functions and methods of the name, and those they pass a parameter on to, write on a parameter that may be
	 * a template.
	 *
	 * @param list<string> $files
	 * @return array<string, string> variable => the first site
	 */
	private function writesOf(string $callee, array $files): array
	{
		$writes = [];
		$visited = [$callee => true];
		$queue = [$callee];
		while ($queue !== []) {
			$name = array_pop($queue);
			foreach ($files as $file) {
				if (!$this->tokenFacts->mentions($file, $name)) {
					continue;
				}

				$uses = $this->usesOf($file);
				if ($uses === null) {
					continue;
				}

				foreach ($uses->parameterWrites($name) as $write) {
					foreach ($this->mayBeATemplate($write['classes']) ? $write['names'] : [] as $variable) {
						$writes[$variable] ??= sprintf('%s:%d', $this->universe->relativePath($file), $write['line']);
					}
				}

				foreach ($uses->parametersPassedTo($name) as $passedTo) {
					if (!isset($visited[$passedTo])) {
						$visited[$passedTo] = true;
						$queue[] = $passedTo;
					}
				}
			}
		}

		return $writes;
	}

	/**
	 * @param list<string> $classes the declared classes of a value, none where nothing declares it
	 */
	private function mayBeATemplate(array $classes): bool
	{
		foreach ($classes as $class) {
			if (
				$class === FileUses::UNKNOWN
				|| !$this->reflectionProvider->hasClass($class)
				|| $this->reflectionProvider->getClass($class)->is(Template::class)
			) {
				return true;
			}
		}

		return $classes === [];
	}

	/**
	 * @return FileUses|null null for test code and a file that does not parse
	 */
	private function usesOf(string $file): ?FileUses
	{
		if ($this->testCode->isExcluded($file)) {
			return null;
		}

		try {
			return $this->uses[$file] ??= FileUses::of($this->parser->parseFile($file));
		} catch (ParserErrorsException $e) { // @codeCoverageIgnoreStart a file that does not parse ends the analysis with its parse error alone
			return null;
		} // @codeCoverageIgnoreEnd
	}

	/**
	 * @param array<string, array<string, string>> $byOwner
	 * @param list<string> $renderers
	 * @return array<string, array<string, array{string, string}>>
	 */
	private function byRenderer(array $byOwner, array $renderers): array
	{
		$writes = [];
		foreach ($renderers as $renderer) {
			if (!$this->reflectionProvider->hasClass($renderer)) {
				continue; // @codeCoverageIgnore a render-side class of the build is one declared in an analysed file
			}

			$reflection = $this->reflectionProvider->getClass($renderer);
			foreach ([$reflection, ...array_values($reflection->getAncestors())] as $class) {
				foreach ($byOwner[strtolower($class->getName())] ?? [] as $variable => $site) {
					$writes[$renderer][$variable] ??= [$class->getName(), $site];
				}
			}

			if (isset($writes[$renderer])) {
				ksort($writes[$renderer], SORT_STRING);
			}
		}

		return $writes;
	}

}
