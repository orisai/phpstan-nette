<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneOneLineDecoyForm extends Form { public function __clone() { parent::__clone(); } } final class FormCloneOneLineOwnForm extends Form { public function __clone() {} }
