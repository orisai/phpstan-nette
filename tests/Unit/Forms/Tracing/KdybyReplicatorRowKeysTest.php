<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use Kdyby\Replicator\Container as ReplicatorContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;
use function iterator_to_array;

/**
 * Why a replicator's rows are keyed `int|string` (ReplicatorMethodReturnTypeExtension, FormValuesProjector): against the
 * real package, createOne() keys a row by an integer, a row read or written by a non-numeric name and the submitted data
 * by a string.
 */
final class KdybyReplicatorRowKeysTest extends BaseTestCase
{

	public function testRowsAreKeyedByTheirNames(): void
	{
		$form = new Form();
		$replicator = new ReplicatorContainer(static function (Container $row): void {
			$row->addText('value');
		});
		$form['rows'] = $replicator;

		$replicator->createOne();
		$replicator->getComponent('red');
		$replicator->setValues(['green' => ['value' => 'x']]);

		self::assertSame([0, 'red', 'green'], array_keys(iterator_to_array($replicator->getContainers())));
		self::assertSame([0, 'red', 'green'], array_keys($form->getValues('array')['rows']));
	}

	public function testTheSubmittedDataNamesRows(): void
	{
		$form = new class () extends Form {

			/**
			 * @return array<string, mixed>
			 */
			protected function receiveHttpData(): array
			{
				return ['rows' => ['orange' => ['value' => 'x'], 3 => ['value' => 'y']], 'send' => ''];
			}

		};
		$form->addSubmit('send');
		$form['rows'] = new ReplicatorContainer(static function (Container $row): void {
			$row->addText('value');
		});
		$replicator = $form['rows'];

		self::assertSame(['orange', 3], array_keys(iterator_to_array($replicator->getContainers())));
	}

}
