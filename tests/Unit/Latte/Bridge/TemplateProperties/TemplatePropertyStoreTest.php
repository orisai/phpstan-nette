<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\TemplatePropertyStore;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function glob;

final class TemplatePropertyStoreTest extends BaseTestCase
{

	private const Answers = [
		'classes' => ['App\FooTemplate' => ['title' => TemplatePropertyStore::INITIALISED]],
		'findings' => [],
	];

	public function testAnswersAreKeptForTheProcessWhereTheDirectoryCannotBeCreated(): void
	{
		$root = TempDirectory::path('template-property-store-file');
		FileSystem::write($root . '/store', 'a file');

		$store = new TemplatePropertyStore($root . '/store', true, true, true);
		$store->replace('key', self::Answers);

		self::assertSame('key', $store->key());
		self::assertSame(TemplatePropertyStore::INITIALISED, $store->stateOf('App\FooTemplate', 'title'));
		self::assertNull((new TemplatePropertyStore($root . '/store', true, true, true))->key());
		FileSystem::delete($root);
	}

	public function testATemporaryFileThatCannotReplaceTheStoreIsRemoved(): void
	{
		$root = TempDirectory::path('template-property-store-occupied');
		FileSystem::createDir($root . '/template-properties.ser');

		$store = new TemplatePropertyStore($root, true, true, true);
		$store->replace('key', self::Answers);

		self::assertSame('key', $store->key());
		self::assertSame([], glob($root . '/*.tmp'));
		self::assertNull((new TemplatePropertyStore($root, true, true, true))->key());
		FileSystem::delete($root);
	}

}
