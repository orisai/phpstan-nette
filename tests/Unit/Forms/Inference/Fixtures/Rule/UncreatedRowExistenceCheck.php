<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsAddedAhead;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCheckedByAnOverride;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsRefusedWhenRead;

final class UncreatedRowExistenceCheck
{

	/** The class may give no row, or its subclass alone creates one */
	public function notCreated(): void
	{
		$form = new AppForm();
		$factory = static function (Container $row): void {
			$row->addText('name');
		};
		$form['ahead'] = new RowsAddedAhead($factory);
		$form['refused'] = new RowsRefusedWhenRead($factory);
		$form['checked'] = new RowsCheckedByAnOverride($factory);
		$ahead = isset($form['ahead'][0]);
		$aheadBelow = isset($form['ahead'][1]['name']);
		$refused = isset($form['refused'][0]);
		$refusedBelow = isset($form['refused'][1]['name']);
		$checked = isset($form['checked'][0]);
	}

}
