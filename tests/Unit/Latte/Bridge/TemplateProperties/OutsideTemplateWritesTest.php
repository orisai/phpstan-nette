<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWrites;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function glob;

final class OutsideTemplateWritesTest extends BaseTestCase
{

	private const Writes = ['App\ChildControl' => ['title' => ['App\ChildControl', 'app/HostPresenter.php:12']]];

	private const Anywhere = ['count' => 'it is assigned when X::show() renders'];

	public function testTheWritesAreReadByAnotherProcessAndNotWhereLatteOrDiscoveryIsOff(): void
	{
		$root = TempDirectory::path('outside-template-writes');
		(new OutsideTemplateWrites($root, true, true))->replace(
			'key',
			self::Writes,
			self::Anywhere,
			'X::show() renders',
		);

		$read = new OutsideTemplateWrites($root, true, true);
		self::assertSame('key', $read->key());
		self::assertSame(self::Writes['App\ChildControl'], $read->writesOnto('App\ChildControl'));
		self::assertSame([], $read->writesOnto('App\OtherControl'));
		self::assertSame([], (new OutsideTemplateWrites($root, true, false))->writesOnto('App\ChildControl'));
		self::assertSame([], (new OutsideTemplateWrites($root, false, true))->writesOnto('App\ChildControl'));
		self::assertSame(self::Anywhere, $read->writesAnywhere());
		self::assertSame('X::show() renders', $read->openRender());
		self::assertSame([], (new OutsideTemplateWrites($root, true, false))->writesAnywhere());
		self::assertNull((new OutsideTemplateWrites($root, true, false))->openRender());

		FileSystem::write($root . '/outside-template-writes.ser', 'not serialized');
		self::assertNull((new OutsideTemplateWrites($root, true, true))->key());
		FileSystem::delete($root);
	}

	public function testWritesAreKeptForTheProcessWhereTheDirectoryCannotBeCreated(): void
	{
		$root = TempDirectory::path('outside-template-writes-file');
		FileSystem::write($root . '/store', 'a file');

		$store = new OutsideTemplateWrites($root . '/store', true, true);
		$store->replace('key', self::Writes, self::Anywhere, 'X::show() renders');

		self::assertSame('key', $store->key());
		self::assertSame(self::Writes['App\ChildControl'], $store->writesOnto('App\ChildControl'));
		self::assertNull((new OutsideTemplateWrites($root . '/store', true, true))->key());
		FileSystem::delete($root);
	}

	public function testATemporaryFileThatCannotReplaceTheStoreIsRemoved(): void
	{
		$root = TempDirectory::path('outside-template-writes-occupied');
		FileSystem::createDir($root . '/outside-template-writes.ser');

		$store = new OutsideTemplateWrites($root, true, true);
		$store->replace('key', self::Writes, self::Anywhere, 'X::show() renders');

		self::assertSame('key', $store->key());
		self::assertSame([], glob($root . '/*.tmp'));
		self::assertNull((new OutsideTemplateWrites($root, true, true))->key());
		FileSystem::delete($root);
	}

}
