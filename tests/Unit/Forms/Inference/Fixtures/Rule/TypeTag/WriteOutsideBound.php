<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag;

/**
 * @orisai-nette-form-read-type int
 * @orisai-nette-form-write-type int|string of int
 */
class WriteOutsideBound extends \Nette\Forms\Controls\BaseControl
{

}
