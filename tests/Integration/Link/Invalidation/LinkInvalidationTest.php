<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;
use function sprintf;
use function str_replace;

/**
 * A link in an unchanged file is judged again when its target's signature, the target's parent, the parameters the
 * target reads or the presenter mapping changes.
 */
final class LinkInvalidationTest extends BaseTestCase
{

	private const MISSING = 'Source.php:11 :: orisai.nette.link.missingArgument :: '
		. "Link destination ':Target:show' passes no value for \$id, which LinkApp\\BasePresenter::actionShow() requires.";

	private const UNDECLARED = 'Source.php:11 :: orisai.nette.link.possiblyUndefinedParameter :: '
		. "Link destination ':Reader:show' passes parameter 'token', which LinkApp\\ReaderPresenter::actionShow() does not declare "
		. 'and no known code reads.';

	private const NOT_FOUND = 'Source.php:11 :: orisai.nette.link.presenterNotFound :: '
		. "Link destination ':Target:show' names presenter 'Target', but class LinkApp\\Moved\\TargetPresenter does not exist.";

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked workers' => [false];
		yield 'spawned workers' => [true];
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testTheLinkFollowsItsTarget(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'link-invalidation',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/link-invalidation.neon',
				$paths,
				$tmpDir,
				['orisai.nette.dic.containerLoader' => $paths[0] . '/loader.php'],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('loader.php', self::loader('LinkApp\*Presenter'));
			$scenario->write('Source.php', self::source());
			$scenario->write('Base.php', self::base('public function actionShow(int $id): void'));
			$scenario->write('Target.php', self::target(''));
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$first = $scenario->settle();
			self::assertSame([self::MISSING], self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('Target.php', self::target('public function actionShow(int $id = 1): void {}'));
			$signature = $scenario->run();
			self::assertSame(
				['Source.php', 'Target.php'],
				$signature->getAnalysedFiles(),
				$signature->getDiagnostics(),
			);
			self::assertSame([], self::findings($signature));

			$scenario->write('Target.php', self::target(''));
			$scenario->settle();
			$scenario->write('Base.php', self::base('public function actionShow(?int $id): void'));
			$parent = $scenario->run();
			self::assertSame(
				['Base.php', 'Source.php', 'Target.php'],
				$parent->getAnalysedFiles(),
				$parent->getDiagnostics(),
			);
			self::assertSame([], self::findings($parent));

			$scenario->write('Base.php', self::base('public function actionShow(int $id): void'));
			self::assertSame([self::MISSING], self::findings($scenario->settle()));

			$scenario->delete('Target.php');
			$gone = $scenario->settle();
			self::assertSame(
				[str_replace('Moved\\', '', self::NOT_FOUND)],
				self::findings($gone),
				$gone->getErrorText(),
			);
			$scenario->write('Target.php', self::target(''));
			self::assertSame([self::MISSING], self::findings($scenario->settle()));

			$scenario->write('loader.php', self::loader('LinkApp\Moved\*Presenter'));
			$mapping = $scenario->run();
			self::assertSame(['Source.php', 'loader.php'], $mapping->getAnalysedFiles(), $mapping->getDiagnostics());
			self::assertSame([self::NOT_FOUND], self::findings($mapping));
			self::assertSame(self::findings($mapping), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame([self::NOT_FOUND], self::findings($edited));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testTheLinkFollowsTheParametersItsTargetReads(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'link-reads-invalidation',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/link-invalidation.neon',
				$paths,
				$tmpDir,
				['orisai.nette.dic.containerLoader' => $paths[0] . '/loader.php'],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('loader.php', self::loader('LinkApp\*Presenter'));
			$scenario->write('Source.php', self::readerSource());
			$scenario->write('Reader.php', self::reader('token'));
			$scenario->write('Reads.php', self::reads('other'));
			$first = $scenario->settle();
			self::assertSame([], self::findings($first), $first->getErrorText());

			$scenario->write('Reader.php', self::reader('other'));
			$method = $scenario->run();
			self::assertSame(['Reader.php', 'Source.php'], $method->getAnalysedFiles(), $method->getDiagnostics());
			self::assertSame([self::UNDECLARED], self::findings($method));

			$scenario->write('Reads.php', self::reads('token'));
			$trait = $scenario->run();
			self::assertSame(
				['Reader.php', 'Reads.php', 'Source.php'],
				$trait->getAnalysedFiles(),
				$trait->getDiagnostics(),
			);
			self::assertSame([], self::findings($trait));
			self::assertSame([], self::findings($scenario->cold()));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testTheLinkFollowsTheMethodGivingItsDestination(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'link-destination-invalidation',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/link-invalidation.neon',
				$paths,
				$tmpDir,
				['orisai.nette.dic.containerLoader' => $paths[0] . '/loader.php'],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('loader.php', self::loader('LinkApp\*Presenter'));
			$scenario->write('Source.php', self::givenSource());
			$scenario->write('Giver.php', self::giver('Names::SHOW'));
			$scenario->write('Names.php', self::names(':Target:show'));
			$scenario->write('Base.php', self::base('public function actionShow(): void'));
			$scenario->write('Target.php', self::target(''));
			$first = $scenario->settle();
			self::assertSame([], self::findings($first), $first->getErrorText());

			$scenario->write('Giver.php', self::giver("':Gone:show'"));
			$body = $scenario->run();
			self::assertSame(['Giver.php', 'Source.php'], $body->getAnalysedFiles(), $body->getDiagnostics());
			self::assertSame([self::gone('Gone')], self::findings($body));

			$scenario->write('Giver.php', self::giver('Names::SHOW'));
			self::assertSame([], self::findings($scenario->settle()));

			$scenario->write('Names.php', self::names(':Lost:show'));
			$constant = $scenario->run();
			self::assertSame(
				['Giver.php', 'Names.php', 'Source.php'],
				$constant->getAnalysedFiles(),
				$constant->getDiagnostics(),
			);
			self::assertSame([self::gone('Lost')], self::findings($constant));
			self::assertSame([self::gone('Lost')], self::findings($scenario->cold()));
		} finally {
			$scenario->cleanup();
		}
	}

	private static function gone(string $presenter): string
	{
		return "Source.php:11 :: orisai.nette.link.presenterNotFound :: Link destination ':$presenter:show' names presenter "
			. "'$presenter', but class LinkApp\\{$presenter}Presenter does not exist.";
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match('~ :: orisai\.nette\.link\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function loader(string $mapping): string
	{
		return sprintf(<<<'PHP'
<?php declare(strict_types = 1);

return new Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer('%s');

PHP, $mapping);
	}

	private static function source(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class SourcePresenter extends Presenter
{
	public function actionDefault(): void
	{
		$this->link(':Target:show');
	}
}

PHP;
	}

	private static function base(string $signature): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

abstract class BasePresenter extends Presenter
{
	$signature
	{
	}
}

PHP;
	}

	private static function target(string $member): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

final class TargetPresenter extends BasePresenter
{
	$member
}

PHP;
	}

	private static function readerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class SourcePresenter extends Presenter
{
	public function actionDefault(): void
	{
		$this->link(':Reader:show', ['token' => 'a']);
	}
}

PHP;
	}

	private static function reader(string $name): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class ReaderPresenter extends Presenter
{
	use Reads;

	public function actionShow(): void
	{
		\$this->read();
	}

	private function read(): void
	{
		\$this->getParameter('$name');
	}
}

PHP;
	}

	private static function reads(string $name): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

trait Reads
{
	private function readMore(): void
	{
		\$this->getParameter('$name');
	}
}

PHP;
	}

	private static function givenSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace LinkApp;

use Nette\Application\UI\Presenter;

final class SourcePresenter extends Presenter
{
	public function actionDefault(): void
	{
		$this->link((new Giver())->destination());
	}
}

PHP;
	}

	private static function giver(string $destination): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

final class Giver
{
	public function destination(): string
	{
		return $destination;
	}
}

PHP;
	}

	private static function names(string $destination): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

final class Names
{
	public const SHOW = '$destination';
}

PHP;
	}

	private static function unrelated(string $value): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace LinkApp;

final class Unrelated
{
	public const VALUE = $value;
}

PHP;
	}

}
