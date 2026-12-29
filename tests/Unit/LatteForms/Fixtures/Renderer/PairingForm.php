<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

use Nette\Application\UI\Form;

/**
 * A Form subclass declaring no constructor, as an application's base form often is: vendor's constructor adds nothing,
 * so the subclass keeps the fixture forms of a class of their own.
 *
 * @orisai-nette-component-generic
 */
final class PairingForm extends Form
{

}
