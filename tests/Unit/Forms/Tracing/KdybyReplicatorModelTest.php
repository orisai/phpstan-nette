<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use Kdyby\Replicator\Container as ReplicatorContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;
use function is_int;
use function iterator_to_array;

/**
 * The model FormsTraceHooks keeps of Kdyby's replicator, against the real package: its own code - attaching it (the
 * monitor its constructor registers), createOne(), remove(), setValues(), getContainers(), isAllFilled() - adds and
 * removes rows only, so a replicator handed to it keeps its own children.
 */
final class KdybyReplicatorModelTest extends BaseTestCase
{

	public function testTheReplicatorsOwnCodeChangesItsRowsOnly(): void
	{
		$form = new Form();
		$replicator = new ReplicatorContainer(static function (Container $row): void {
			$row->addText('x');
		}, 2);
		$replicator->addSubmit('addNode');
		self::assertSame(['addNode'], self::own($replicator));

		$form['rows'] = $replicator;
		self::assertSame(['addNode'], self::own($replicator));
		self::assertSame(['0', '1'], self::rows($replicator));

		$replicator->createOne();
		$rows = iterator_to_array($replicator->getContainers());
		$replicator->remove($rows[0]);
		$replicator->setValues(['r' => ['x' => 'a']]);
		$replicator->isAllFilled();
		$replicator->countFilledWithout();
		iterator_to_array($replicator->getContainers());
		$replicator->getButtons();

		self::assertSame(['addNode'], self::own($replicator));
		self::assertSame(['1', '2', 'r'], self::rows($replicator));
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

		return $names;
	}

}
