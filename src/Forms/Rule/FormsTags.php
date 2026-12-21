<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\DisablerTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ModifierTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadByArgTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReplicatorTag;
use OriPhpstan\Nette\Support\Tag\ClassTags;
use OriPhpstan\Nette\Support\Tag\MethodTags;

final class FormsTags implements MethodTags, ClassTags
{

	private bool $enabled;

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ControlAnnotationValueTypeReader $reader)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reader = $reader;
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function getMethodTags(): array
	{
		return [
			$this->reader->getAddsTag(), new DisablerTag($this->reader), new ModifierTag(
				$this->reader,
			), new ReadByArgTag($this->reader),
			new ReplicatorTag($this->reader),
		];
	}

	public function getClassTags(): array
	{
		return $this->reader->getClassTags();
	}

}
