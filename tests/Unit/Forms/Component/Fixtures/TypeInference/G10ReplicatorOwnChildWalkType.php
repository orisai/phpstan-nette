<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\TypeInference;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\FmReplicatorOwnChildControl;
use function PHPStan\Testing\assertType;

/**
 * The ContainerModel walk channel — the one a .latte uses; G9SeparatorPathOwnChildType exercises
 * FormAccessExpressionTypeResolver instead. Every offset below is rooted at a component read, so it
 * is resolved by ContainerModel::walk() through ComponentModelAccessDynamicReturnTypeExtension,
 * exactly as a template's $control['form'][…] is.
 */
final class G10ReplicatorOwnChildWalkType
{

	public function render(FmReplicatorOwnChildControl $control): void
	{
		// A control added straight onto the replicator (addDynamic()'s return value) reached through a
		// mid-chain replicator segment: its OWN type, not the row's and not a bare IComponent.
		assertType('Nette\Forms\Controls\SubmitButton', $control['form']['outer']['rep']['addNode']);

		// The separator-joined spelling of the same runtime lookup - Nette's Container::getComponent()
		// splits on IComponent::NameSeparator, so both must answer identically.
		assertType('Nette\Forms\Controls\SubmitButton', $control['form']['outer']['rep-addNode']);

		// No regression on the ROW path: an integer offset is still a row of the replicator, never an
		// own child.
		assertType('Nette\Forms\Container{x: string}', $control['form']['outer']['rep'][0]);

		// A name that is no own child is a row Kdyby creates under it; the separator spelling degrades
		// to the wrapped class's own ArrayAccess answer - never ErrorType.
		assertType('Nette\ComponentModel\IComponent', $control['form']['outer']['rep-nope']);
		assertType('Nette\Forms\Container', $control['form']['outer']['rep']['nope']);

		// A DECIMAL segment past the replicator is a dynamically created row (Nette casts an int
		// offset to a string, and NameRegexp accepts digits), so every spelling of row 0's 'x' is the
		// same lookup on this channel too.
		assertType('Nette\Forms\Container{x: string}', $control['form']['outer']['rep']['0']);
		assertType('Nette\Forms\Controls\TextInput', $control['form']['outer']['rep'][0]['x']);
		assertType('Nette\Forms\Controls\TextInput', $control['form']['outer']['rep']['0-x']);
		assertType('Nette\Forms\Controls\TextInput', $control['form']['outer']['rep-0-x']);
		assertType('Nette\Forms\Controls\TextInput', $control['form']['outer-rep-0-x']);

		// An empty segment names no component Container::addComponent() could ever have registered:
		// getComponent() throws, so the path is the error type FormShapeUnknownAccessRule reports
		// ("invalid segment") - and in particular must NOT reach classHop(), where ucfirst('') finds
		// Container::createComponent() itself.
		assertType('*ERROR*', $control['form']['outer-']);
		assertType('*ERROR*', $control['form']['outer']['rep--x']);
	}

}
