<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class RemovesData
{

	/**
	 * @param mixed $data
	 */
	public function declared($data): void
	{
		unset($data['form']);
		$data->removeComponent($data['form']);
		$data->offsetUnset('form');
	}

	/**
	 * @param array<string, mixed>|null $rows
	 */
	public function nullableArray(?array $rows): void
	{
		unset($rows['form']);
	}

	public function untyped($data): void
	{
		unset($data['form']);
		$data->removeComponent($data['form']);
	}

	public function captured($data): callable
	{
		return static function () use ($data): void {
			unset($data['form']);
		};
	}

	/**
	 * @return array<string, string>
	 */
	public function labels(): array
	{
		return ['remove' => 'removeComponent', 'detach' => 'setParent'];
	}

	public function described(): string
	{
		return 'offsetUnset';
	}

}
