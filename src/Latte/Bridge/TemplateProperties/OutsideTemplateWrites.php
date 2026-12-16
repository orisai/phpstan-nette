<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use function bin2hex;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_string;
use function mkdir;
use function random_bytes;
use function rename;
use function serialize;
use function unlink;
use function unserialize;

/**
 * The variables first-party code writes on the template of another object, by each renderer class the object may be,
 * beside the discovery store: written once in the coordinator, read by every process.
 *
 * @phpstan-type Writes array<string, array<string, array{string, string}>>
 */
final class OutsideTemplateWrites
{

	private const FILE_NAME = 'outside-template-writes.ser';

	private string $directory;

	private bool $enabled;

	/** @var array{key: string|null, writes: Writes}|null */
	private ?array $loaded = null;

	public function __construct(string $directory, bool $latteEnabled, bool $discoveryEnabled)
	{
		$this->directory = $directory;
		$this->enabled = $latteEnabled && $discoveryEnabled;
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function key(): ?string
	{
		return $this->load()['key'];
	}

	/**
	 * @param Writes $writes renderer class => variable => [the class of the value written through, the first site]
	 */
	public function replace(string $key, array $writes): void
	{
		$this->loaded = ['key' => $key, 'writes' => $writes];
		if (!is_dir($this->directory) && !@mkdir($this->directory, 0777, true) && !is_dir($this->directory)) {
			return;
		}

		$path = $this->directory . '/' . self::FILE_NAME;
		$temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
		if (@file_put_contents($temporary, serialize($this->loaded)) === false || !@rename($temporary, $path)) {
			@unlink($temporary);
		}
	}

	/**
	 * The variables code outside the class's render paths may write on the template of an object of the class.
	 *
	 * @return array<string, array{string, string}> variable => [the class of the value written through, the first site]
	 */
	public function writesOnto(string $rendererClass): array
	{
		return $this->enabled ? $this->load()['writes'][$rendererClass] ?? [] : [];
	}

	/**
	 * @return array{key: string|null, writes: Writes}
	 */
	private function load(): array
	{
		if ($this->loaded !== null) {
			return $this->loaded;
		}

		$contents = @file_get_contents($this->directory . '/' . self::FILE_NAME);
		$data = $contents === false ? false : @unserialize($contents, ['allowed_classes' => false]);
		if (!is_array($data) || !is_string($data['key'] ?? null) || !is_array($data['writes'] ?? null)) {
			return $this->loaded = ['key' => null, 'writes' => []];
		}

		/** @var array{key: string, writes: Writes} $data */
		return $this->loaded = $data;
	}

}
