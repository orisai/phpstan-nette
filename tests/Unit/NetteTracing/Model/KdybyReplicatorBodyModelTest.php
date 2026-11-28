<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Kdyby\Replicator\Container as ReplicatorContainer;
use Nette\Application\UI\Form as ApplicationForm;
use Nette\Forms\Container;
use Nette\Forms\Form;
use OriPhpstan\Nette\NetteTracing\Model\NetteBodyModels;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;
use function file_get_contents;
use function is_int;
use function iterator_to_array;
use function sort;

/**
 * What models/KdybyReplicatorContainer.php claims of the real package (kdyby/forms-replicator 2.0 and 3.0): attached to
 * a form, the replicator builds each row with its factory on a new container, the rows the default count asks for on a
 * form not submitted, the rows the submitted data names (an array under a name no child has), and on a submitted form
 * while forced one more as long as fewer exist; an application form builds nothing before it reaches a presenter;
 * createOne() without a name takes the next free index; getContainers() gives the rows, never the own children.
 */
final class KdybyReplicatorBodyModelTest extends BaseTestCase
{

	public function testTheModelReplacesTheAttachChain(): void
	{
		$files = (new NetteBodyModels())->modelFiles();
		$methods = [];
		foreach ((new NodeFinder())->findInstanceOf(
			(new ParserFactory())->createForNewestSupportedVersion()->parse(
				(string) file_get_contents($files[ReplicatorContainer::class]),
			) ?? [],
			ClassMethod::class,
		) as $method) {
			$methods[] = $method->name->toString();
		}

		sort($methods);
		self::assertSame(['attached', 'createDefault', 'createOne', 'getContainers', 'loadHttpData'], $methods);
	}

	public function testNoDefaultRowsOnAFormNotSubmitted(): void
	{
		[$replicator, $built] = self::attached(new SubmittedForm(null), 0);
		self::assertSame([], self::rows($replicator));
		self::assertSame(0, $built());
	}

	public function testTheDefaultRowsOnAFormNotSubmitted(): void
	{
		[$replicator, $built] = self::attached(new SubmittedForm(null), 3);
		self::assertSame(['0', '1', '2'], self::rows($replicator));
		self::assertSame(3, $built());
		self::assertSame(['addNode'], self::own($replicator));
	}

	public function testTheSubmittedRowsWithoutTheDefaultOnes(): void
	{
		[$replicator, $built] = self::attached(self::submitted(['a' => ['x' => '1'], 'b' => ['x' => '2']]), 3);
		self::assertSame(['a', 'b'], self::rows($replicator));
		self::assertSame(2, $built());
	}

	public function testOnlyAnArrayUnderANameNoChildHasIsASubmittedRow(): void
	{
		[$replicator, $built] = self::attached(self::submitted([
			'a' => ['x' => '1'],
			'scalar' => '1',
			'addNode' => ['x' => '1'],
		]), 0);
		self::assertSame(['a'], self::rows($replicator));
		self::assertSame(1, $built());
	}

	public function testAnApplicationFormBuildsNoRowBeforeAPresenter(): void
	{
		[$replicator, $built] = self::attached(new ApplicationForm(), 2);
		self::assertSame([], self::rows($replicator));
		self::assertSame(0, $built());
	}

	public function testForcedDefaultRowsOnASubmittedForm(): void
	{
		[$replicator, $built] = self::attached(self::submitted(['0' => ['x' => '1']]), 3, true);
		self::assertSame(['0', '1', '2'], self::rows($replicator));
		self::assertSame(3, $built());
	}

	public function testCreateOneTakesTheNextIndex(): void
	{
		[$replicator, $built] = self::attached(new SubmittedForm(null), 2);
		$replicator->createOne();
		$replicator->createOne('named');
		self::assertSame(['0', '1', '2', 'named'], self::rows($replicator));
		self::assertSame(4, $built());
		self::assertSame(['addNode'], self::own($replicator));
	}

	/**
	 * @param array<int|string, mixed> $rows
	 */
	private static function submitted(array $rows): SubmittedForm
	{
		return new SubmittedForm(['rows' => $rows, SubmittedForm::TRACKER => 'form']);
	}

	/**
	 * @return array{ReplicatorContainer, callable(): int}
	 */
	private static function attached(Form $form, int $createDefault, bool $forceDefault = false): array
	{
		$built = 0;
		$replicator = new ReplicatorContainer(static function (Container $row) use (&$built): void {
			$built++;
			$row->addText('x');
		}, $createDefault, $forceDefault);
		$replicator->addSubmit('addNode');
		$form['rows'] = $replicator;

		return [$replicator, static function () use (&$built): int {
			return $built;
		}];
	}

	/**
	 * @return list<string>
	 */
	private static function own(ReplicatorContainer $replicator): array
	{
		$names = [];
		foreach ($replicator->getComponents() as $name => $component) {
			if (!$component instanceof Container) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}

	/**
	 * @return list<string>
	 */
	private static function rows(ReplicatorContainer $replicator): array
	{
		$names = [];
		foreach (array_keys(iterator_to_array($replicator->getContainers())) as $name) {
			$names[] = is_int($name) ? (string) $name : $name;
		}

		sort($names);

		return $names;
	}

}
