<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag;

/**
 * @orisai-nette-form-read-type int
 * @orisai-nette-form-read-type string
 * A sentence naming @orisai-nette-form-write-type is no tag.
 * @orisai-nette-form-write-type int
 */
class Twice extends \Nette\Forms\Controls\BaseControl
{

}
