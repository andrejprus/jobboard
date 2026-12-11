<?php

namespace Database\Seeders;

use App\Actions\Avatars\AssignDemoAvatars;
use Illuminate\Database\Seeder;

final class UserAvatarsSeeder extends Seeder
{
    public function run(AssignDemoAvatars $assign): void
    {
        $assign();
    }
}
