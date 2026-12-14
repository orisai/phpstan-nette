<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\CompleteTemplateProbePresenter;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;
use Tests\OriPhpstan\Nette\Toolkit\TemplateFactories;

/**
 * nette/application 3.3: sendTemplate() runs completeTemplate() with the template it sends, so an override completes
 * it.
 *
 * @group latte3
 */
final class CompleteTemplateParityTest extends BaseTestCase
{

	public function testTheOverrideCompletesTheSentTemplate(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '^3.3');
		$presenter = new CompleteTemplateProbePresenter();
		$presenter->autoCanonicalize = false;
		PresenterFactory::inject($presenter, null, TemplateFactories::create(new UiLatteFactory()));

		$response = $presenter->run(new Request('Complete', 'GET', ['action' => 'default']));

		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(Template::class, $template);
		self::assertSame(1, $template->getParameters()['completed'] ?? null);
	}

}
