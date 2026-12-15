<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneOneLineTraitDecoyForm extends Form { public function copy() { parent::__clone(); } } trait FormCloneOneLineTrait { public function copy() {} }
