<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Controls\TextInput;

/**
 * @orisai-nette-form-read-type int|null
 * @orisai-nette-form-write-type int|null
 */
final class WriteSubclassIntInput extends TextInput
{

}
