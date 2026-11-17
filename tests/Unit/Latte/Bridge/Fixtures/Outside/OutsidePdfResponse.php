<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\Response;
use Nette\Application\UI\Template;
use Nette\Http\IRequest;
use Nette\Http\IResponse;

final class OutsidePdfResponse implements Response
{

	private Template $template;

	public function __construct(Template $template)
	{
		$this->template = $template;
	}

	public function send(IRequest $httpRequest, IResponse $httpResponse): void
	{
		echo $this->template->renderToString();
	}

}
