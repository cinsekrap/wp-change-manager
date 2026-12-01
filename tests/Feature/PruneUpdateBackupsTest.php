<?php

namespace Tests\Feature;

use App\Services\UpdateService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Every update leaves a full copy of the app behind. The nightly clean-up keeps
 * the newest ten and deletes the rest.
 */
class PruneUpdateBackupsTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir().'/acme-backups-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->storage.'/app/backups');
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    /** One backup a day, oldest first, for versions 2.1.0 to 2.<n>.0. */
    private function backups(int $count): array
    {
        $names = [];

        for ($i = 1; $i <= $count; $i++) {
            $name = sprintf('pre-update-2.%d.0-202611%02d-230000.zip', $i, $i);
            file_put_contents($this->storage.'/app/backups/'.$name, 'zip');
            $names[] = $name;
        }

        return $names;
    }

    private function remaining(): array
    {
        return collect(File::files($this->storage.'/app/backups'))->map->getFilename()->sort()->values()->all();
    }

    public function test_it_keeps_the_newest_ten_and_deletes_the_rest(): void
    {
        $names = $this->backups(13);

        $this->artisan('backups:prune')->assertSuccessful();

        // Oldest three gone, though by name "2.10.0" sorts before "2.2.0".
        $this->assertEqualsCanonicalizing(array_slice($names, 3), $this->remaining());
    }

    public function test_ten_or_fewer_are_left_alone(): void
    {
        $names = $this->backups(10);

        $this->artisan('backups:prune')->assertSuccessful();

        $this->assertEqualsCanonicalizing($names, $this->remaining());
    }

    public function test_only_update_backups_are_touched(): void
    {
        $this->backups(12);
        file_put_contents($this->storage.'/app/backups/something-else.zip', 'zip');

        $this->artisan('backups:prune')->assertSuccessful();

        $this->assertContains('something-else.zip', $this->remaining());
        $this->assertCount(11, $this->remaining());
    }

    public function test_the_updates_page_lists_backups_newest_first(): void
    {
        $this->backups(11);

        $listed = array_column(app(UpdateService::class)->getBackups(), 'filename');

        $this->assertSame('pre-update-2.11.0-20261111-230000.zip', $listed[0]);
        $this->assertSame('pre-update-2.1.0-20261101-230000.zip', end($listed));
    }
}
