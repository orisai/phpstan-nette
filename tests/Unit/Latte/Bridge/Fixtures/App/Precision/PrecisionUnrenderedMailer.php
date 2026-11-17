<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use InvalidArgumentException;
use Nette\Application\UI\Template;
use stdClass;

final class PrecisionUnrenderedMailer
{

	/** @var Template|stdClass */
	public $template;

	public function prepare(?string $subject): void
	{
		if ($subject === null) {
			throw new InvalidArgumentException('A subject is required.');
		}

		$this->template->subject = $subject;
		$this->fill();
		try {
			$this->template->addFilter('upper', 'strtoupper');
		} finally {
			$this->template->addFilter('trimmed', 'trim');
		}
	}

	public function prepareReminder(): void
	{
		$this->template->reminder = true;
	}

	private function fill(): void
	{
		$this->template->sender = 'office';
	}

}
