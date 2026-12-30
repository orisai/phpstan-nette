<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Index;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\InterproceduralShapeKey;
use OriPhpstan\Nette\Forms\Index\FileFactIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationFact;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestFileFinder;
use Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures\OrderedRegistrationIndex;
use function array_map;
use function getcwd;
use function implode;
use function is_dir;
use function ksort;
use function sha1;
use function trim;

final class RegistrationIndexTest extends BaseTestCase
{

	private const NS = 'RegIdxFx';

	/** @var list<string> */
	private array $dirs = [];

	protected function tearDown(): void
	{
		parent::tearDown();
		foreach ($this->dirs as $dir) {
			if (is_dir($dir)) {
				FileSystem::delete($dir);
			}
		}
	}

	public function testTheFactoriesOfATraitAreOfTheClassesUsingIt(): void
	{
		$dir = $this->makeDir();
		$this->write($dir, 'Factories.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

trait Makes
{

	protected function createComponentMade(): void
	{
	}

}

abstract class Base
{

	abstract protected function createComponentForm(): void;

	protected function createComponent(string $name): void
	{
	}

}

final class User extends Base
{

	use Makes;

	protected function createComponentForm(): void
	{
	}

}

PHP);

		self::assertSame(
			['made' => [self::NS . '\User' => false], 'form' => [self::NS . '\Base' => true, self::NS . '\User' => false]],
			$this->makeIndex([$dir])->componentFactories(),
		);
	}

	public function testTwoFileUniverseBuildsTheMutationMap(): void
	{
		$dir = $this->makeDir();
		$alpha = $this->write($dir, 'Alpha.php', $this->alphaFixture());
		$this->write($dir, 'Beta.php', $this->betaFixture());

		$index = $this->makeIndex([$dir]);

		$orderSites = $index->componentMutationSites('order');
		self::assertCount(1, $orderSites, 'two statements of one method with the same fact dedupe to one contribution');
		self::assertSame($alpha, $orderSites[0]['file']);
		self::assertSame(
			[
				'kind' => RegistrationFact::KIND_COMPONENT_MUTATION,
				'mutatingClass' => self::NS . '\Alpha',
				'ownerScope' => RegistrationFact::OWNER_SELF,
				'ownerComponent' => '',
				'mutatedComponent' => 'order',
				'handOverCallee' => null,
				'mutatingMethod' => 'attached',
				'via' => RegistrationFact::VIA_DIRECT,
				'below' => [],
				'getters' => [],
				'getter' => null,
			],
			$orderSites[0]['fact']->toArray(),
		);

		self::assertCount(1, $index->componentMutationSites('payment'));
		self::assertSame([], $index->componentMutationSites('nonExistent'));
	}

	public function testAMutationBelowAComponentIsOneOfEveryComponentOnThePath(): void
	{
		$dir = $this->makeDir();
		$this->write($dir, 'Nested.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

class Owner
{

	protected function rows()
	{
		$form = $this['form'];

		return $form['rows'];
	}

	protected function lead()
	{
		return $this->rows()['lead'];
	}

	protected function cyclic()
	{
		return $this->cyclic()['form'];
	}

}

class Nested extends Owner
{

	public function literal(): void
	{
		$this['ctrl']['form']['in']->addText('x');
	}

	public function joined(): void
	{
		$this['form-in']->addText('x');
	}

	public function computed(string $name): void
	{
		$this['form'][$name]->addText('x');
	}

	public function iterated(): void
	{
		foreach ($this['form']['rows']->getContainers() as $row) {
			$row->addText('x');
		}
	}

	public function returned(): void
	{
		$this->lead()->addText('x');
	}

	public function either(): void
	{
		$container = $this['form']['a'] ?? $this['form']['b'];
		$container->addText('x');
	}

	public function unrelated(): void
	{
		$this['form']['in']->getControlPrototype()->addClass('x');
		$this->cyclic()->addText('x');
	}

}

PHP);

		$sites = [];
		foreach ($this->makeIndex([$dir])->componentMutationSites('form') as ['fact' => $fact]) {
			if ($fact->getMutatedComponent() === RegistrationFact::MUTATED_ANY) {
				continue;
			}

			$sites[$fact->getMutatingMethod()][] = trim(
				$fact->getOwnerScope() . ' ' . $fact->getOwnerComponent() . ' ' . implode('-', $fact->getBelow())
					. ' ' . implode(' ', $fact->getGetters()),
			);
		}

		ksort($sites);
		self::assertSame(
			[
				'computed' => ['self  ?'],
				'either' => ['self  a', 'self  b'],
				'iterated' => ['self  rows-*-?'],
				'joined' => ['self  in-!'],
				'literal' => ['component ctrl in'],
				'returned' => [
					'self  rows-lead ' . self::NS . '\Owner::rows ' . self::NS . '\Owner::lead',
				],
			],
			$sites,
		);
	}

	public function testAWorkerStoresTheFactsOfTheFirstFileOfASourceForThePrimingToRead(): void
	{
		$dir = $this->makeDir();
		$first = $this->write($dir, 'Alpha.php', $this->alphaFixture());
		$copy = $this->write($dir, 'AlphaCopy.php', $this->alphaFixture());
		$other = $this->write($dir, 'Beta.php', $this->betaFixture());
		$store = $this->makeDir();

		$workerFacts = new FileFactIndex(new FormShapeCache($store), $this->parser(), new RegistrationRecognizer());
		$worker = new RegistrationIndex([$dir], $this->finder(), $workerFacts);
		$worker->store($copy);
		self::assertSame(0, $workerFacts->getExtracted(), 'the copy is stored under the first file of its source');
		$worker->store($first);
		$worker->store($other);
		self::assertSame(2, $workerFacts->getExtracted());

		$mainFacts = new FileFactIndex(new FormShapeCache($store), $this->parser(), new RegistrationRecognizer());
		$main = new RegistrationIndex([$dir], $this->finder(), $mainFacts);
		$main->prime($other);
		self::assertSame(0, $mainFacts->getExtracted(), 'the priming reads every file of the universe from the store');
		self::assertCount(1, $main->componentMutationSites('payment'));

		FileSystem::write($other, $this->betaFixture() . "\n// changed\n");
		$changed = new FileFactIndex(new FormShapeCache($store), $this->parser(), new RegistrationRecognizer());
		(new RegistrationIndex([$dir], $this->finder(), $changed))->prime($other);
		self::assertSame(1, $changed->getExtracted(), 'a changed file is extracted again');
	}

	public function testATraitDeclaredMutationReKeysToTheUsingClassTransitively(): void
	{
		$dir = $this->makeDir();
		$file = $this->write($dir, 'Chain.php', $this->traitChainFixture());

		$sites = $this->makeIndex([$dir])->componentMutationSites('inner');
		self::assertCount(1, $sites, 'a trait-declared mutation re-keys to the using class only, never to the trait');
		self::assertSame($file, $sites[0]['file'], 'the contributing file stays the trait declaration');
		self::assertSame(self::NS . '\UsesChain', $sites[0]['fact']->getMutatingClass());
	}

	public function testTraitCycleTerminates(): void
	{
		$dir = $this->makeDir();
		$this->write($dir, 'Cycle.php', $this->traitCycleFixture());

		self::assertSame([], $this->makeIndex([$dir])->componentMutationSites('cyc'));
	}

	public function testFingerprintAndMapsAreInvariantToUniverseOrder(): void
	{
		$dir = $this->makeDir();
		$alpha = $this->write($dir, 'Alpha.php', $this->alphaFixture());
		$beta = $this->write($dir, 'Beta.php', $this->betaFixture());

		$forward = $this->makeIndexWithOrder([$dir], [$alpha, $beta]);
		$reversed = $this->makeIndexWithOrder([$dir], [$beta, $alpha]);

		$key = InterproceduralShapeKey::forComponentMutation('shared');
		self::assertSame($forward->fingerprint($key), $reversed->fingerprint($key));
		self::assertSame(
			$this->normalize($forward->componentMutationSites('shared')),
			$this->normalize($reversed->componentMutationSites('shared')),
		);
	}

	public function testFingerprintMovesWhenMutationRemoved(): void
	{
		$withDir = $this->makeDir();
		$this->write($withDir, 'Alpha.php', $this->alphaFixture());

		$withoutDir = $this->makeDir();
		$this->write($withoutDir, 'Alpha.php', $this->alphaWithoutMutationFixture());

		$key = InterproceduralShapeKey::forComponentMutation('order');

		$with = $this->makeIndex([$withDir])->fingerprint($key);
		$without = $this->makeIndex([$withoutDir])->fingerprint($key);

		self::assertNotSame($with, $without, 'removing the mutation moves the key fingerprint');
		self::assertSame(
			sha1(''),
			$without,
			'a key that lost its only contributor collapses to the empty-set fingerprint',
		);
	}

	public function testZeroContributorFingerprintIsStableAndDefined(): void
	{
		$dir = $this->makeDir();
		$this->write($dir, 'Alpha.php', $this->alphaFixture());

		$index = $this->makeIndex([$dir]);
		$other = $this->makeIndex([$dir]);

		$absent = InterproceduralShapeKey::forComponentMutation('ghost');
		$absentToo = InterproceduralShapeKey::forComponentMutation('phantom');

		self::assertSame(sha1(''), $index->fingerprint($absent));
		self::assertSame($index->fingerprint($absent), $other->fingerprint($absent), 'stable across instances');
		self::assertSame(
			$index->fingerprint($absent),
			$index->fingerprint($absentToo),
			'every zero-contributor key shares the same defined fingerprint',
		);
	}

	public function testAFileThatDoesNotParseContributesNothing(): void
	{
		$dir = $this->makeDir();
		$this->write($dir, 'Alpha.php', $this->alphaFixture());
		$this->write($dir, 'Broken.php', "<?php\n\nclass {\n");

		self::assertCount(1, $this->makeIndex([$dir])->componentMutationSites('order'));
	}

	public function testATraitMutationReKeysToTheUsingClass(): void
	{
		$dir = $this->makeDir();
		$file = $this->write($dir, 'Mover.php', $this->traitMutationFixture());

		$index = $this->makeIndex([$dir]);

		$sites = $index->componentMutationSites('form');
		self::assertSame($file, $sites[0]['file']);
		self::assertSame(
			[
				[
					'kind' => RegistrationFact::KIND_COMPONENT_MUTATION,
					'mutatingClass' => self::NS . '\UsesMover',
					'ownerScope' => 'self',
					'ownerComponent' => '',
					'mutatedComponent' => 'form',
					'handOverCallee' => null,
					'mutatingMethod' => 'move',
					'via' => RegistrationFact::VIA_INDIRECT,
					'below' => [],
					'getters' => [],
					'getter' => null,
				],
			],
			array_map(static fn (array $site): array => $site['fact']->toArray(), $sites),
		);
		self::assertSame([], $index->componentMutationSites(RegistrationFact::MUTATED_ANY));
		self::assertNotSame(
			sha1(''),
			$index->currentFingerprint(InterproceduralShapeKey::forComponentMutation('form')),
		);
	}

	public function testAUniverseThatCannotBeReadHasNoCurrentFingerprint(): void
	{
		$dir = $this->makeDir();

		$index = $this->makeIndexWithOrder([$dir], [$dir . '/Missing.php']);

		self::assertNull($index->currentFingerprint(InterproceduralShapeKey::forComponentMutation('form')));
	}

	/**
	 * @param list<array{file: string, fact: RegistrationFact}> $sites
	 * @return list<array{file: string, fact: array<string, mixed>}>
	 */
	private function normalize(array $sites): array
	{
		return array_map(
			static fn (array $site): array => ['file' => $site['file'], 'fact' => $site['fact']->toArray()],
			$sites,
		);
	}

	/**
	 * @param list<string> $analysedPaths
	 */
	private function makeIndex(array $analysedPaths): RegistrationIndex
	{
		return new RegistrationIndex($analysedPaths, $this->finder(), $this->facts());
	}

	/**
	 * @param list<string> $analysedPaths
	 * @param list<string> $order
	 */
	private function makeIndexWithOrder(array $analysedPaths, array $order): RegistrationIndex
	{
		return new OrderedRegistrationIndex($analysedPaths, $this->finder(), $this->facts(), $order);
	}

	private function facts(): FileFactIndex
	{
		return new FileFactIndex(new FormShapeCache($this->makeDir()), $this->parser(), new RegistrationRecognizer());
	}

	private function finder(): FileFinder
	{
		return TestFileFinder::create((string) getcwd());
	}

	private function parser(): Parser
	{
		return new class implements Parser {

			/** @return array<Stmt> */
			public function parseFile(string $file): array
			{
				return $this->parseString(FileSystem::read($file));
			}

			/** @return array<Stmt> */
			public function parseString(string $sourceCode): array
			{
				try {
					$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse($sourceCode) ?? [];
				} catch (Error $e) {
					// @phpstan-ignore phpstanApi.constructor (the exception PHPStan's parsers throw is what has to be met)
					throw new ParserErrorsException([$e], null);
				}

				$traverser = new NodeTraverser();
				$traverser->addVisitor(new NameResolver());

				/** @var array<Stmt> */
				return $traverser->traverse($stmts);
			}

		};
	}

	private function makeDir(): string
	{
		$dir = TempDirectory::path('registration-index-test');
		FileSystem::createDir($dir);
		$this->dirs[] = $dir;

		return $dir;
	}

	private function write(string $dir, string $name, string $php): string
	{
		$path = $dir . '/' . $name;
		FileSystem::write($path, $php);

		return $path;
	}

	private function alphaFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

class Alpha
{

	public function attached(): void
	{
		$this['order']->addText('note');
		$this['order']->addText('comment');
		$this['shared']->addText('alpha');
	}

}

PHP;
	}

	private function alphaWithoutMutationFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

class Alpha
{

	public function attached(): void
	{
	}

}

PHP;
	}

	private function betaFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

class Beta
{

	public function attached(): void
	{
		$this['payment']->addText('amount');
		$this['shared']->addText('beta');
	}

}

PHP;
	}

	private function traitChainFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

trait RegInner
{

	public function attached(): void
	{
		$this['inner']->addText('note');
	}

}

trait RegOuter
{

	use RegInner;

}

class UsesChain
{

	use RegOuter;

}

PHP;
	}

	private function traitMutationFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

trait TreeMover
{

	public function move(Container $child): void
	{
		$child->setParent($this['form']);
	}

}

class UsesMover
{

	use TreeMover;

}

PHP;
	}

	private function traitCycleFixture(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

namespace RegIdxFx;

trait CycA
{

	use CycB;

	public function attached(): void
	{
		$this['cyc']->addText('note');
	}

}

trait CycB
{

	use CycA;

}

PHP;
	}

}
