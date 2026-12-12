<?php

namespace App\Services\JobCategories;

use Illuminate\Support\Str;
use RuntimeException;

final class EditorialBranches
{
    /** @return array<string,array<string,array<string,string>>> */
    public static function read(): array
    {
        $base = database_path('data/occupations');
        $source = $base.'/jobboard-branches.txt';
        $directory = $base.'/translations/branches';
        $manifest = json_decode(file_get_contents($directory.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        if (hash_file('sha256', $source) !== $manifest['source_sha256']) {
            throw new RuntimeException('JobBoard branch order changed. Review the translation alignment first.');
        }

        $tree = [];
        foreach (self::lines($source) as $row) {
            [$parent, , $branches] = explode('|', $row, 3);
            foreach (explode(';', $branches) as $name) {
                $code = $parent.'--'.Str::slug($name);
                if (isset($tree[$parent][$code]) || blank($name)) {
                    throw new RuntimeException("Invalid JobBoard branch {$code}.");
                }
                $tree[$parent][$code] = ['en' => $name];
            }
        }

        foreach ($manifest['files'] as $locale => $pack) {
            if (! preg_match('/^[a-z]{2,3}([_-][a-zA-Z0-9]+)*$/D', $locale)) {
                throw new RuntimeException('Invalid branch translation locale.');
            }
            $file = $directory.'/'.$locale.'.txt';
            if (! is_file($file) || hash_file('sha256', $file) !== $pack['sha256']) {
                throw new RuntimeException("Invalid JobBoard branch translations for {$locale}.");
            }

            $seen = [];
            $count = 0;
            foreach (self::lines($file) as $row) {
                [$parent, $translation] = explode('|', $row, 2);
                $translated = explode(';', $translation);
                if (isset($seen[$parent]) || ! isset($tree[$parent]) || count($translated) !== count($tree[$parent])) {
                    throw new RuntimeException("Misaligned branch translations for {$parent} in {$locale}.");
                }
                $seen[$parent] = true;
                foreach (array_keys($tree[$parent]) as $index => $code) {
                    $label = $translated[$index];
                    if (blank($label) || $label !== trim($label) || ! mb_check_encoding($label, 'UTF-8')) {
                        throw new RuntimeException("Empty or invalid label for {$code} in {$locale}.");
                    }
                    $tree[$parent][$code][$locale] = $label;
                    $count++;
                }
            }

            if (count($tree) !== count($seen) || $count !== $pack['rows']) {
                throw new RuntimeException("Incomplete branch translation pack for {$locale}.");
            }
        }

        return $tree;
    }

    /** @return list<string> */
    private static function lines(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines) {
            throw new RuntimeException("Missing JobBoard branch source {$path}.");
        }

        return $lines;
    }
}
