<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

class RegisteringMethodForm extends Form
{

	public function buildEverything(): void
	{
		$this->addText('alpha');
		$this->addCheckbox('beta');
	}

	public function configureOnly(): void
	{
		$this->setAction('/somewhere');
	}

	public function buildUnderAParameterName(string $name): void
	{
		$this->addText($name);
	}

	public function swapOne(): void
	{
		$this->removeComponent($this['gamma']);
		$this->addText('delta');
	}

	public function buildThroughAHelper(): void
	{
		$this->buildEverything();
	}

	public function buildOnlyWhen(bool $when): void
	{
		if ($when) {
			$this->addText('epsilon');
		}
	}

}

class RegisteringMethodFactoryForm extends Form
{

	protected function createComponentSub(): TextInput
	{
		return new TextInput();
	}

}

/**
 * A build method called ON the tracked form — `$form->buildEverything()`, declared on the form and
 * registering into `$this`. What it registers is in the shape, as for the same builder handed the
 * form as an ARGUMENT or called from the form's own constructor.
 *
 * A call that registers nothing — a setter, an accessor, a vendor method that only reads the
 * component tree — leaves the shape closed, which is what the closed assertions below are for.
 *
 * `Container::getComponent()` creates and attaches inside an `if`, and is the very read the absence
 * rule judges: an already-attached name skips the block, and a receiver declaring no
 * `createComponent<Ucname>` reaches a null component and adds nothing, so a correct
 * `$form->getComponent('nope')` report stays certain.
 */
final class RegisteringMethodOnTracked
{

	public function builtByAMethodOnTheForm(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->buildEverything();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  alpha: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  beta: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The bound, stated as a project method: a body that registers nothing is not descended into and
	 * the shape stays CLOSED, so `$form['anything']` is still reported.
	 */
	public function aMethodRegisteringNothingLeavesTheShapeClosed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->configureOnly();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The same bound on the vendor surface, which is the half that decides whether absence reporting
	 * survives at all: Nette's own readers and setters register nothing, so none of them is followed.
	 */
	public function aVendorSetterLeavesTheShapeClosed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->setDefaults([]);
		$form->setMethod('POST');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The descent resolves what it can and degrades on the rest by its own rules: a registration under
	 * a name the callee's body does not state opens the shape rather than inventing the caller's
	 * argument as the component's name.
	 */
	public function aParameterNamedRegistrationOpens(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->buildUnderAParameterName('delta');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  delta: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** A callee that also removes a component is followed: the swap leaves the name it adds. */
	public function aSubtractingBuilderIsNotFollowed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->swapOne();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  delta: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * A builder whose every registration sits inside a branch. The descent is not gated on a
	 * registration every path reaches: it does not assume the branch ran, it walks the callee and
	 * meets presences at the callee's own joins, so `epsilon` comes back MAYBE.
	 *
	 * Reads of it neither resolve to a proof nor report an absence, and `epsilon` is never missing
	 * from a CLOSED shape.
	 */
	public function aConditionalOnlyBuilderIsFollowed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->buildOnlyWhen(true);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  epsilon?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	// A read of an absent child is reported where it stands; the code after it is analysed as if the read had succeeded,
	// so what was added before it is still there.
	public function aReadOfAnAbsentChildDoesNotEndThePath(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->getComponent('nope');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The other proof, and the one that is pure attachment: a child the state definitely holds makes
	 * `isset($this->components[$name])` true, so the whole lazy block is skipped whatever factories the
	 * class declares.
	 */
	public function aReadOfAnAttachedChildIsNotFollowed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->getComponent('gamma');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The arm that is NOT a proof, so the descent happens and degrades honestly: the form declares
	 * `createComponentSub()`, so reading `sub` really does create and attach one. Open, never closed —
	 * the answer a read that may create has to get.
	 */
	public function aReadThatCanRunAFactoryIsFollowed(): void
	{
		$form = new RegisteringMethodFactoryForm();
		$form->addText('gamma');
		$form->getComponent('sub');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodFactoryForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  sub: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * A name the call does not spell literally leaves both conditions unanswered, so it degrades the
	 * same way.
	 */
	public function aReadUnderAnUnreadableNameIsFollowed(string $name): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->getComponent($name);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** A build method that only delegates is followed into the helper it calls. */
	public function aDelegatingBuilderIsNotFollowed(): void
	{
		$form = new RegisteringMethodForm();
		$form->addText('gamma');
		$form->buildThroughAHelper();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert\RegisteringMethodForm{
			  alpha: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  beta: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			  gamma: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

}
