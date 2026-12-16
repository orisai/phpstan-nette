<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use OriPhpstan\Nette\Link\Destination\Destination;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\Destination\DestinationProblem;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\DestinationCases;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * The grammar of every supported nette/application line, on the cases its runtime parity test runs against the
 * installed one.
 */
final class DestinationGrammarTest extends TestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{string, LinkContext::*, list<mixed>, string, string}>
	 */
	public static function provideCases(): iterable
	{
		return DestinationCases::cases();
	}

	/**
	 * @param LinkContext::* $context
	 * @param list<mixed> $args
	 *
	 * @dataProvider provideCases
	 */
	public function testEachLineReadsTheDestination(
		string $destination,
		string $context,
		array $args,
		string $model31,
		string $model32
	): void
	{
		self::assertSame($model31, self::read('3.1.15', $destination, $context));
		self::assertSame($model32, self::read('3.2.0', $destination, $context));
		self::assertSame($model32, self::read('3.3.1', $destination, $context));
	}

	public function testTheProblemsSayWhatIsWrong(): void
	{
		$grammar = new DestinationGrammar('3.3.1');

		self::assertProblem(
			DestinationProblem::COMPONENT_LINKS_PRESENTER,
			'Link destination \':Target:show\' names a presenter, but a component other than a presenter links only signals.',
			$grammar->parse(':Target:show', LinkContext::COMPONENT),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \':probe:toggle!\' names a component with an empty name.',
			$grammar->parse(':probe:toggle!', LinkContext::PRESENTER),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \'probe:!\' names an empty signal.',
			$grammar->parse('probe:!', LinkContext::PRESENTER),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \'\' is not valid.',
			$grammar->parse('', LinkContext::PRESENTER),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \'::show\' names no presenter after the leading colon.',
			$grammar->parse('::show', LinkContext::PRESENTER),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Signal link \'click!\' needs a component: LinkGenerator links only presenter actions.',
			$grammar->parse('click!', LinkContext::GENERATOR),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \'show\' names no presenter: LinkGenerator needs \'Presenter:action\'.',
			$grammar->parse('show', LinkContext::GENERATOR),
		);

		$grammar31 = new DestinationGrammar('3.1.15');
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \'//Target:show\' is not valid for LinkGenerator, which takes \'Presenter:action\' with an optional fragment.',
			$grammar31->parse('//Target:show', LinkContext::GENERATOR),
		);
		self::assertProblem(
			DestinationProblem::INVALID,
			'Link destination \':Target:show\' starts with a colon, which LinkGenerator of nette/application 3.1 refuses.',
			$grammar31->parse(':Target:show', LinkContext::GENERATOR),
		);
	}

	/**
	 * @param LinkContext::* $context
	 */
	private static function read(string $version, string $destination, string $context): string
	{
		$parsed = (new DestinationGrammar($version))->parse($destination, $context);

		return $parsed instanceof Destination ? $parsed->describe() : DestinationCases::PROBLEM;
	}

	/**
	 * @param Destination|DestinationProblem $parsed
	 */
	private static function assertProblem(string $kind, string $message, $parsed): void
	{
		self::assertInstanceOf(DestinationProblem::class, $parsed);
		self::assertSame([$kind, $message], [$parsed->getKind(), $parsed->getMessage()]);
	}

}
