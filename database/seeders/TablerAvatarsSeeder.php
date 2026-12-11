<?php

namespace Database\Seeders;

use App\Services\Avatars\TablerAvatarCatalog;
use Illuminate\Database\Seeder;

final class TablerAvatarsSeeder extends Seeder
{
    public function run(TablerAvatarCatalog $catalog): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if ($catalog->hasManifest()) {
            $catalog->import();
        } else {
            $this->command?->warn('The official Tabler avatar collection has not been installed.');
        }
    }
}
