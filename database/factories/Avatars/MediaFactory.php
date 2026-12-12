<?php

namespace Database\Factories\Avatars;

use App\Models\Avatars\AvatarAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @extends Factory<AvatarAsset> */
final class MediaFactory extends Factory
{
    protected $model = AvatarAsset::class;

    public function definition(): array
    {
        $key = (string) Str::uuid();

        return [
            'source' => 'fixture', 'key' => $key, 'name' => 'Fixture',
            'width' => 24, 'height' => 24, 'mime' => 'image/png',
            'path' => 'avatars/fixtures/'.$key.'.png',
            'sha256' => static fn (array $attrs) => hash('sha256', self::rasterFixture($attrs['key'])),
            'assignable' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(static function (AvatarAsset $asset): void {
            if ($asset->source === 'fixture' && app()->environment('testing')) {
                Storage::disk('local')->put($asset->path, self::rasterFixture($asset->key));
            }
        });
    }

    private static function rasterFixture(string $key): string
    {
        $image = imagecreatetruecolor(24, 24);
        $color = hexdec(substr(hash('sha256', $key), 0, 6));
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
