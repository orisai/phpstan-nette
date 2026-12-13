<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

use Nette\Application\UI\Form;

// A Form subclass that declares no constructor of its own, as an application's base form often is.
// The traced shapes read vendor's constructor as adding nothing, so a bare
// `new Nette\Application\UI\Form` is closed the same way (FormMacroVerdictMatrixSpawnTest); the
// subclass keeps the fixture forms of a class of their own.
final class PairingForm extends Form
{

}
