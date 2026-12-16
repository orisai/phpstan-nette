<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\AnnotatedReplicatorContainer;

final class ReplicatorOffsetAccess
{

	// no error — a replicator's rows are created on demand and keyed by index, so a runtime int
	// offset is legitimate
	public function runtimeIntOffset(int $i): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});

		$form['rows'][$i];
	}

	/**
	 * no error — a string offset on a bare replicator leaf stays silent: a named control added straight onto the
	 * replicator holder is a legitimate pattern.
	 */
	public function stringOffset(): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});

		$form['rows']['addNode'];
	}

	// sanity control — the core rule still reports a genuinely out-of-range constant array offset,
	// proving this harness detects offsetAccess.notFound when it should
	public function constantArrayOffsetStillReported(): void
	{
		$arr = [1, 2, 3];
		$arr[5];
	}

	public function constructedReplicator(): void
	{
		$rows = new Replicator(static function (Container $row): void {
			$row->addText('x');
		});
		$rows[0];
	}

	public function attachedReplicator(): void
	{
		$form = new AppForm();
		$rows = new Replicator(static function (Container $row): void {
			$row->addText('x');
		});
		$form['rows'] = $rows;
		$rows[0];
	}

	public function containerThatMayBeAReplicator(Container $container): void
	{
		$container[0];
	}

	public function formIsNoReplicator(AppForm $form): void
	{
		$form[0];
	}

	public function taggedReplicator(AnnotatedReplicatorContainer $rows): void
	{
		$rows[0];
	}

	public function containerSubclassIsNoReplicator(FormContainer $container): void
	{
		$container[0];
	}

}
