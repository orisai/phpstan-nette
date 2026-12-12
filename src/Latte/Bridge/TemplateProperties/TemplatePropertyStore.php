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

// The answers of the build (TemplatePropertyJudge) beside the discovery store, under the key of everything they were
// computed from: the build writes them once in the coordinator, every process reads them. Findings are keyed by the
// class whose code holds their line (null for the class's own line).
/**
 * @phpstan-type Finding array{kind: TemplatePropertyStore::KIND_*, template: string, property: string, renderer: string, line: int|null, certain: bool, path: string, others: int, tip: string|null}
 * @phpstan-type Answers array{classes: array<string, array<string, TemplatePropertyStore::*>>, findings: array<string, list<Finding>>}
 */
final class TemplatePropertyStore
{

	public const INITIALISED = 'initialised';

	public const REPORTED = 'reported';

	public const KIND_UNINITIALIZED = 'uninitialized';

	public const KIND_UNATTACHED_RENDER = 'unattachedRender';

	public const KIND_TYPE_ERROR = 'typeError';

	public const KIND_NOT_FOLLOWED = 'notFollowed';

	private const FILE_NAME = 'template-properties.ser';

	private string $directory;

	private bool $enabled;

	/** @var array{key: string|null, answers: Answers}|null */
	private ?array $loaded = null;

	public function __construct(
		string $directory,
		bool $latteEnabled,
		bool $discoveryEnabled,
		bool $checkUninitializedProperties
	)
	{
		$this->directory = $directory;
		$this->enabled = $latteEnabled && $discoveryEnabled && $checkUninitializedProperties;
	}

	// The answers need the discovery build, and they refine PHPStan's checkUninitializedProperties.
	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function key(): ?string
	{
		return $this->load()['key'];
	}

	/**
	 * @param Answers $answers
	 */
	public function replace(string $key, array $answers): void
	{
		$this->loaded = ['key' => $key, 'answers' => $answers];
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
	 * @return array<string, self::*>
	 */
	public function propertiesOf(string $templateClass): array
	{
		return $this->load()['answers']['classes'][$templateClass] ?? [];
	}

	/**
	 * @return self::*|null
	 */
	public function stateOf(string $templateClass, string $property): ?string
	{
		return $this->propertiesOf($templateClass)[$property] ?? null;
	}

	/**
	 * @return list<Finding>
	 */
	public function findingsAt(string $class): array
	{
		return $this->load()['answers']['findings'][$class] ?? [];
	}

	/**
	 * @return array{key: string|null, answers: Answers}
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
			|| !is_array($data['answers']['classes'] ?? null)
			|| !is_array($data['answers']['findings'] ?? null)
		) {
			return $this->loaded = ['key' => null, 'answers' => ['classes' => [], 'findings' => []]];
		}

		/** @var array{key: string, answers: Answers} $data */
		return $this->loaded = $data;
	}

}
