<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\Support\TokenFactsStore;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ReflectionProvider;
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
 * object may be: the class of the value written through or a subclass, none for a value of no known class.
 *
 * @phpstan-import-type OpenRender from DiscoveryFact
 */
final class OutsideTemplateWriteIndex
{

	private const FORMAT_VERSION = 2;

	private OutsideTemplateWrites $store;

	private TokenFactsStore $tokenFacts;

	private Parser $parser;

	private TestCode $testCode;

	private LatteUniverse $universe;

	private OpenQuestions $questions;

	private ReflectionProvider $reflectionProvider;

	private UseClassResolver $useClasses;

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
		foreach ($files as $file) {
			if (
				$this->testCode->isExcluded($file)
				|| !$this->tokenFacts->mentions($file, 'template') && !$this->tokenFacts->mentions($file, 'gettemplate')
			) {
				continue;
			}

			try {
				$ast = $this->parser->parseFile($file);
			} catch (ParserErrorsException $e) { // @codeCoverageIgnoreStart a file that does not parse ends the analysis with its parse error alone
				continue;
			} // @codeCoverageIgnoreEnd

			$site = $this->universe->relativePath($file);
			foreach (FileUses::of($ast)->uses() as $use) {
				if ($use['kind'] !== 'write' || $use['member'] === null) {
					continue;
				}

				foreach ($this->useClasses->resolved($use['owners']) as $owner) {
					if ($owner !== FileUses::UNKNOWN) {
						$byOwner[$owner][$use['member']] ??= sprintf('%s:%d', $site, $use['line']);
					}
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

		ksort($anywhere, SORT_STRING);
		$this->store->replace(
			$key,
			$byOwner === [] ? [] : $this->byRenderer($byOwner, $renderers),
			$anywhere,
			$openRender,
		);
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
