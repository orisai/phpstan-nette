<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;

/**
 * @orisai-nette-component-scope
 * @orisai-nette-component-scope parent
 * @orisai-nette-component-scope owner read
 * @orisai-nette-component-scope parent look
 * @orisai-nette-component-scope parent|parent read
 * @orisai-nette-component-scope parent read|read
 * @orisai-nette-component-scope parent read | write
 * @orisai-nette-component-scope parent read form.email
 * @orisai-nette-component-scope parent read form Nette\Forms\Form
 * @orisai-nette-component-scope parent add form 1x
 * @orisai-nette-component-scope parent add form Nette\Forms\Form more
 */
final class InvalidControl extends Control
{

}
