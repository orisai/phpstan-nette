<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys;

use Nette\Forms\Controls\SelectBox;

/**
 * @orisai-nette-form-choice single int
 * @orisai-nette-form-choice-open string
 * @orisai-nette-form-read-type int|string|null
 */
class OpenRead extends SelectBox
{

}
