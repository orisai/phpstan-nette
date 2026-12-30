<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Latte3;

use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\UIExtension;
use Nette\Bridges\FormsLatte\FormsExtension;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\UnderPresenter;

/**
 * nette/forms 3.3: {form scope x} inside a form renders the enclosing form's container x, as the form sites read it.
 *
 * @group latte3
 */
final class FormScopeRuntimeParityTest extends BaseTestCase
{

	public function testANestedFormScopeRendersTheEnclosingFormsContainer(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/forms', '^3.3');
		$control = UnderPresenter::attach(new class extends Control {

			protected function createComponentUser(): Form
			{
				$form = new Form();
				$form->setAction('/');
				$form->addContainer('address')->addText('street');

				return $form;
			}

		});

		$engine = new Engine();
		$engine->setLoader(new StringLoader());
		$engine->addExtension(new UIExtension($control));
		$engine->addExtension(new FormsExtension());

		$html = $engine->renderToString('{form user}{form scope address}{input street}{/form}{/form}');

		self::assertStringContainsString('name="address[street]"', $html);
	}

}
