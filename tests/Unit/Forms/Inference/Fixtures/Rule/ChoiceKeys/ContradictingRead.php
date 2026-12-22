<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys;

use Nette\Forms\Controls\SelectBox;

/**
 * @orisai-nette-form-choice single 'cz'|'pl'|'sk'
 * @orisai-nette-form-read-type int|null
 */
class ContradictingRead extends SelectBox
{

}
