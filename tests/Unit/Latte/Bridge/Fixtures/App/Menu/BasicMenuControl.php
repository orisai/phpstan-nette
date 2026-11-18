<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Menu;

use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Utils\Strings;
use function array_pop;
use function explode;
use function file_exists;

abstract class BasicMenuControl extends MenuBaseControl
{

	private TemplateFactory $templateFactory;

	public function __construct(TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function createTemplate(?string $class = null): Template
	{
		$template = $this->templateFactory->createTemplate();
		$parts = explode('\\', static::class);
		$className = array_pop($parts);
		if ($className !== '') {
			$fileName = Strings::firstLower($className);
			if (file_exists(__DIR__ . '/' . $fileName . '.latte')) {
				$template->setFile(__DIR__ . '/' . $fileName . '.latte');
			} elseif (file_exists(__DIR__ . '/default.latte')) {
				$template->setFile(__DIR__ . '/default.latte');
			}
		}

		$template->items = ['a' => 'b'];
		$template->activeItem = static fn (string $url): bool => $url !== '';

		return $template;
	}

}
