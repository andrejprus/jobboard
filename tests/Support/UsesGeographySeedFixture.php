<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;

trait UsesGeographySeedFixture
{
    protected function useGeographySeedFixture(): void
    {
        $directory = sys_get_temp_dir().'/jobboard-geography-seed-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($directory));

        $files = [];
        foreach (require base_path('tools/testing/browser-geography.php') as $path => $records) {
            $target = $directory.'/'.$path;
            File::ensureDirectoryExists(dirname($target));
            $json = json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            File::put($target, $json);
            $files[$path] = ['sha256' => hash('sha256', $json), 'records' => count($records)];
        }
        File::put($directory.'/manifest.json', json_encode(['version' => 'test-geography', 'files' => $files], JSON_THROW_ON_ERROR));
        config(['geography.dataset_path' => $directory]);
    }
}
