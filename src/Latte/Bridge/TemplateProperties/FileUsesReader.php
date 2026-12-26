<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Support\StoringFileReader;
use OriPhpstan\Trace\Support\TestCode;
use function file_get_contents;
use function preg_match;
use function substr;

/** Has the workers store the uses of the files the template builds are likely to ask for. */
final class FileUsesReader implements StoringFileReader
{

	private const LIKELY = '~template|createComponent~i';

	private FileUsesStore $uses;

	private TestCode $testCode;

	public function __construct(FileUsesStore $uses, TestCode $testCode)
	{
		$this->uses = $uses;
		$this->testCode = $testCode;
	}

	public function read(string $file): void
	{
		// The builds read the uses they ask for.
	}

	public function store(string $file): void
	{
		if (
			substr($file, -4) === '.php'
			&& !$this->testCode->isExcluded($file)
			&& preg_match(self::LIKELY, (string) @file_get_contents($file)) === 1
		) {
			$this->uses->of($file);
			$this->uses->release();
		}
	}

	public function finish(): void
	{
		// The store keeps each file's uses as they are read.
	}

}
