<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

use ArrayObject;
use function class_exists;

if (!class_exists(TemplateTypeCustomsConditionalFixture::class, false)) {
	/**
	 * @extends ArrayObject<int, string>
	 */
	final class TemplateTypeCustomsConditionalFixture extends ArrayObject
	{

		public function plain(): string
		{
			return '';
		}

	}
}
