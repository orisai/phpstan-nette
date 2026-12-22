<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Kdyby\Replicator\Container as ReplicatorContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function get_class;
use function iterator_to_array;

/**
 * Against kdyby/forms-replicator 2.0 and 3.0: createComponent() creates a row for every name it does not hold; an own
 * child's name is the child, only an invalid name throws.
 */
final class KdybyReplicatorUnknownNameTest extends BaseTestCase
{

	public function testAnUnknownNameOnAnAttachedReplicatorIsARow(): void
	{
		$replicator = self::replicator(2);
		$form = new Form();
		$form['rows'] = $replicator;

		self::assertSame(
			Container::class,
			get_class($replicator['nope']), // @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent
		);
		self::assertSame(
			Container::class,
			get_class($form['rows-other']), // @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent
		);
		self::assertTrue(isset($replicator['third']));
		self::assertSame(['0', '1', 'nope', 'other', 'third'], self::rows($replicator));
		self::assertSame(['addNode'], self::own($replicator));
		self::assertSame('x', $replicator['nope']['x']->getName());
	}

	public function testAnUnknownNameOnAnUnattachedReplicatorIsARow(): void
	{
		$replicator = self::replicator(2);

		self::assertSame(Container::class, get_class($replicator['nope']));
		self::assertSame(Container::class, get_class($replicator['5']));
		self::assertSame(['nope', '5'], self::rows($replicator));
	}

	public function testAnInvalidNameThrows(): void
	{
		$this->expectException(InvalidArgumentException::class);
		self::replicator(0)['no.pe'];
	}

	private static function replicator(int $createDefault): ReplicatorContainer
	{
		$replicator = new ReplicatorContainer(static function (Container $row): void {
			$row->addText('x');
		}, $createDefault);
		$replicator->addSubmit('addNode');

		return $replicator;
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
		foreach (iterator_to_array($replicator->getContainers()) as $name => $row) {
			$names[] = (string) $name;
		}

		return $names;
	}

}
