<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use function array_key_exists;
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
 * The variables first-party code gives a template no render of it is seen to: written on the template of another object,
 * by each renderer class the object may be, or passed to a render that may be of any template.
 *
 * @phpstan-type Writes array<string, array<string, array{string, string}>>
 * @phpstan-type Customs array<'filter'|'function'|'tag', array<string, string>>
 * @phpstan-type Data array{key: string|null, writes: Writes, anywhere: array<string, string>, openRender: string|null, customs: Customs}
 */
final class OutsideTemplateWrites
{

	private const FILE_NAME = 'outside-template-writes.ser';

	private string $directory;

	private bool $enabled;

	/** @var Data|null */
	private ?array $loaded = null;

	public function __construct(string $directory, bool $latteEnabled, bool $discoveryEnabled)
	{
		$this->directory = $directory;
		$this->enabled = $latteEnabled && $discoveryEnabled;
	}

	public function key(): ?string
	{
		return $this->load()['key'];
	}

	/**
	 * @param Writes $writes renderer class => variable => [the class of the value written through, the first site]
	 * @param array<string, string> $anywhere variable => why any template may have it
	 * @param string|null $openRender a render that may be of any template, in words
	 * @param Customs $customs the filters, functions and tags any template may have => why
	 */
	public function replace(string $key, array $writes, array $anywhere, ?string $openRender, array $customs = []): void
	{
		$this->loaded = [
			'key' => $key,
			'writes' => $writes,
			'anywhere' => $anywhere,
			'openRender' => $openRender,
			'customs' => $customs,
		];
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
	 * The variables any template may have.
	 *
	 * @return array<string, string> variable => why
	 */
	public function writesAnywhere(): array
	{
		return $this->enabled ? $this->load()['anywhere'] : [];
	}

	/**
	 * The filters, functions and tags any template may have.
	 *
	 * @return Customs by the name => why
	 */
	public function customsAnywhere(): array
	{
		return $this->enabled ? $this->load()['customs'] : [];
	}

	/**
	 * A render that may be of any template, in words.
	 *
	 * @return string|null null where the file of every render is known
	 */
	public function openRender(): ?string
	{
		return $this->enabled ? $this->load()['openRender'] : null;
	}

	/**
	 * @return Data
	 */
	private function load(): array
	{
		if ($this->loaded !== null) {
			return $this->loaded;
		}

		$contents = @file_get_contents($this->directory . '/' . self::FILE_NAME);
		$data = $contents === false ? false : @unserialize($contents, ['allowed_classes' => false]);
		if (
			!is_array($data)
			|| !is_string($data['key'] ?? null)
			|| !is_array($data['writes'] ?? null)
			|| !is_array($data['anywhere'] ?? null)
			|| !array_key_exists('openRender', $data)
			|| !is_array($data['customs'] ?? null)
		) {
			return $this->loaded = [
				'key' => null,
				'writes' => [],
				'anywhere' => [],
				'openRender' => null,
				'customs' => [],
			];
		}

		/** @var Data $data */
		return $this->loaded = $data;
	}

}
