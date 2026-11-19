<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use function array_unique;
use function array_values;
use function dirname;
use function implode;
use function realpath;
use function sort;

// The render contexts of a renderer of Fixtures/Soundness: every context, its variables, the variables assigned after
// it (late) and what opens it.
trait DescribesRenderContexts
{

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	public function described(string $class): array
	{
		$root = realpath(__DIR__ . '/../Fixtures/Soundness');
		self::assertNotFalse($root);

		$described = [];
		foreach ($this->walk($root)->factsFor($class)->getRenderContexts() as $context) {
			$variables = [];
			foreach ($context->getVariables() as $name => $variable) {
				$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
			}

			$late = [];
			foreach ($context->getLateVariables() as $name) {
				$late[] = $name;
			}

			$openings = [];
			foreach ($context->getOpenings() as $opening) {
				$openings[] = $opening['type'] . ':' . $opening['reason'];
			}

			sort($variables);
			sort($late);
			$openings = array_values(array_unique($openings));
			sort($openings);
			$described[] = $context->getLabel() . ' ' . $context->getFile() . ': ' . implode(', ', $variables)
				. ($late === [] ? '' : '; late: ' . implode(', ', $late))
				. ($openings === [] ? '' : '; open: ' . implode(', ', $openings));
		}

		sort($described);

		return $described;
	}

	private function walk(string $root): RenderFactsAssembler
	{
		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			ScopeValueTypers::create(self::getContainer()),
			null,
			[],
		);
	}

}
