<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use stdClass;
use function sprintf;

final class PrecisionStringRenderControl extends Control
{

	public string $html = '';

	private stdClass $holder;

	public function __construct()
	{
		$this->holder = new stdClass();
	}

	public function renderProperty(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/property.latte');
		$template->position = 'property';
		$this->holder()->html = (string) $template;
	}

	public function renderItem(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/item.latte');
		$template->position = 'item';
		$this->html = ['html' => $template->renderToString()]['html'];
	}

	public function renderArgument(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/argument.latte');
		$template->position = 'argument';
		$this->html = sprintf('<div>%s</div>', (string) $template);
	}

	public function renderCondition(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/condition.latte');
		$template->position = 'condition';
		if ((string) $template !== '') {
			$this->html = 'rendered';
		}
	}

	public function renderInterpolated(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/interpolated.latte');
		$template->position = 'interpolated';
		$this->html = "<div>{$template}</div>";
	}

	public function renderConcatenated(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/concatenated.latte');
		$template->position = 'concatenated';
		$this->html = '<div>' . $template;
	}

	public function renderEchoed(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/echoed.latte');
		$template->position = 'echoed';
		echo $template;
	}

	public function renderReturned(): string
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/positions/returned.latte');
		$template->position = 'returned';

		return (string) $template;
	}

	private function holder(): stdClass
	{
		return $this->holder;
	}

}
