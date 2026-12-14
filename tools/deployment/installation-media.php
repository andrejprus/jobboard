<?php

declare(strict_types=1);

function installationMedia(string $base, array $payload, bool $createOnly = false): array
{
    clearstatcache(true);
    if (! str_ends_with($base, '/storage/app') || realpath($base) !== $base || ! is_dir($base)) {
        throw new RuntimeException('media-root');
    }

    $store = new InstallationMediaStore($base, $createOnly);

    return match ($payload['op'] ?? null) {
        'media-probe' => $store->probe($payload['files']),
        'media-write' => $store->write($payload['files']),
        'media-verify' => $store->verify($payload['paths']),
        'media-finish' => $store->finish($payload['paths'], $payload['verified']),
        default => throw new RuntimeException('media-operation'),
    };
}

final class InstallationMediaStore
{
    private const CLASSES = [
        'avatars', 'career-avatars', 'career-certificates', 'career-covers', 'career-portfolio',
        'chat-attachments', 'company-documents', 'company-media', 'company-verification',
        'library-images', 'recruitment-documents', 'resumes', 'studio-media',
    ];

    public function __construct(private readonly string $base, private readonly bool $createOnly = false) {}

    private function validate(string $name): void
    {
        if (strlen($name) > 360
            || ! preg_match('~^(private|public)/(?:[A-Za-z0-9][A-Za-z0-9_-]*/)*[A-Za-z0-9][A-Za-z0-9_-]*\.([A-Za-z0-9]+)$~D', $name, $match)
            || ($match[1] === 'private' && ! in_array(explode('/', $name, 3)[1], self::CLASSES, true))
            || ! (in_array(strtolower($match[2]), ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xlsx', 'csv', 'txt'], true)
                || preg_match('~^private/recruitment-documents/[1-9][0-9]*/(?:job|application|interview|task|scorecard|offer|talent_entry|report)/[1-9][0-9]*/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\.json$~D', $name)
                || (str_starts_with($name, 'private/resumes/') && strtolower($match[2]) === 'html'))) {
            throw new RuntimeException('media-path');
        }
    }

    private function regular(string $path): bool
    {
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw new RuntimeException('media-link');
        }
        if (! file_exists($path)) {
            return false;
        }
        if (! is_file($path) || lstat($path)['nlink'] !== 1) {
            throw new RuntimeException('media-type');
        }

        return true;
    }

    private function locate(string $name, bool $create = false): string
    {
        $this->validate($name);
        $parent = $this->base;
        foreach (explode('/', dirname($name)) as $folder) {
            $parent .= '/'.$folder;
            clearstatcache(true, $parent);
            if (is_link($parent)) {
                throw new RuntimeException('media-folder');
            }
            if (! file_exists($parent)) {
                if (! $create) {
                    break;
                }
                if (! mkdir($parent, str_starts_with($name, 'private/') ? 0700 : 0755)) {
                    throw new RuntimeException('media-mkdir');
                }
            }
            if (! is_dir($parent)) {
                throw new RuntimeException('media-directory');
            }
        }

        return $this->base.'/'.$name;
    }

    public function probe(array $files): array
    {
        if (count($files) > 4096) {
            throw new RuntimeException('media-limit');
        }
        $matches = '';
        foreach ($files as [$name, $digest]) {
            $path = $this->locate($name);
            $matches .= $this->regular($path) && ! $this->regular($this->partial($name))
                && hash_file('sha256', $path) === $digest ? '1' : '0';
        }

        return ['matches' => $matches];
    }

    public function write(array $files): array
    {
        if (! $files || count($files) > 500) {
            throw new RuntimeException('media-limit');
        }
        $size = 0;
        $budget = 5 * 1024 * 1024 - 1024;
        foreach ($files as [$name, $digest, $total, $offset, $encoded]) {
            $budget -= strlen($encoded) + 512;
            if ($budget < 0 || ! preg_match('/^[a-f0-9]{64}$/D', $digest)
                || ! is_int($offset) || ! is_int($total) || $offset < 0 || $offset > $total) {
                throw new RuntimeException('media-chunk');
            }
            $block = base64_decode($encoded, true);
            if ($block === false || ($block === '' && $total !== 0)
                || strlen($block) > 3 * 1024 * 1024 || $offset + strlen($block) > $total) {
                throw new RuntimeException('media-content');
            }
            $this->append($name, $digest, $total, $offset, $block);
            $size += strlen($block);
            unset($block);
        }

        return ['chunks' => count($files), 'size' => $size];
    }

    private function partial(string $name): string
    {
        // The incomplete file is outside both served disks. A retry restarts at offset zero.
        return $this->base.'/.jobboard-upload-'.hash('sha256', $name).'.part';
    }

    private function append(string $name, string $digest, int $total, int $offset, string $block): void
    {
        $path = $this->locate($name, true);
        if ($this->regular($path) && $this->createOnly) {
            throw new InstallationMismatch('file conflict');
        }
        $part = $this->partial($name);
        $exists = $this->regular($part);
        if ($offset === 0 && $exists && ! unlink($part)) {
            throw new RuntimeException('media-restart');
        }
        if ($offset && (! $exists || filesize($part) !== $offset)) {
            throw new RuntimeException('media-offset');
        }
        $stream = fopen($part, $offset === 0 ? 'xb' : 'r+b');
        if (! $stream) {
            throw new RuntimeException('media-open');
        }
        try {
            if (! chmod($part, 0600) || fseek($stream, $offset) !== 0
                || fwrite($stream, $block) !== strlen($block) || ! fflush($stream)) {
                throw new RuntimeException('media-write');
            }
        } finally {
            fclose($stream);
        }
        if ($offset + strlen($block) !== $total) {
            return;
        }
        if (! $this->regular($part) || filesize($part) !== $total || hash_file('sha256', $part) !== $digest) {
            unlink($part);
            throw new RuntimeException('media-hash');
        }
        if (str_starts_with($name, 'public/') && ! chmod($part, 0644)) {
            throw new RuntimeException('media-mode');
        }
        if ($this->createOnly) {
            $reservation = @fopen($path, 'xb');
            if (! $reservation) {
                $detail = strtolower(error_get_last()['message'] ?? '');
                foreach (['quota exceeded', 'no space left', 'file exists', 'permission denied'] as $issue) {
                    if (str_contains($detail, $issue)) {
                        throw new InstallationMismatch('file reservation '.$issue);
                    }
                }
                throw new InstallationMismatch('file reservation failed');
            }
            fclose($reservation);
        }
        if (! rename($part, $path)) {
            if ($this->createOnly) {
                unlink($path);
            }
            throw new RuntimeException('media-rename');
        }
    }

    private function names(string $prefix): Generator
    {
        $directory = $this->base.'/'.$prefix;
        if (is_link($directory)) {
            throw new RuntimeException('media-link');
        }
        if (! file_exists($directory)) {
            return;
        }
        foreach (new FilesystemIterator($directory) as $entry) {
            $leaf = $entry->getFilename();
            $name = $prefix.'/'.$leaf;
            if ($entry->isLink()) {
                throw new RuntimeException('media-link');
            }
            if ($entry->isDir()) {
                if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $leaf)) {
                    throw new RuntimeException('media-directory');
                }
                yield from $this->names($name);
            } elseif (! in_array($leaf, ['.gitignore', '.DS_Store'], true)) {
                $this->validate($name);
                yield $name;
            }
        }
    }

    public function verify(array $paths, array &$extras = []): array
    {
        clearstatcache(true);
        $wanted = array_fill_keys($paths, true);
        if (count($wanted) !== count($paths)) {
            throw new RuntimeException('media-duplicates');
        }
        $names = [...$this->names('private'), ...$this->names('public')];
        sort($names, SORT_STRING);
        $manifest = hash_init('sha256');
        $stale = hash_init('sha256');
        $size = $count = 0;
        foreach ($names as $name) {
            $path = $this->base.'/'.$name;
            if (! $this->regular($path) || ($bytes = filesize($path)) === false || ! ($digest = hash_file('sha256', $path))) {
                throw new RuntimeException('media-read');
            }
            $keep = isset($wanted[$name]);
            hash_update($keep ? $manifest : $stale, $name."\0".$bytes."\0".$digest."\n");
            if ($keep) {
                $size += $bytes;
                $count++;
            } else {
                $extras[$name] = $digest;
            }
        }
        if ($count !== count($wanted)) {
            throw new RuntimeException('media-missing');
        }

        return [
            'count' => $count, 'size' => $size, 'sha256' => hash_final($manifest),
            'extra' => count($extras), 'stale' => hash_final($stale),
        ];
    }

    public function finish(array $paths, array $verified): array
    {
        $extras = [];
        $actual = $this->verify($paths, $extras);
        ksort($actual);
        ksort($verified);
        if ($actual !== $verified) {
            throw new RuntimeException('media-changed');
        }
        foreach ($extras as $name => $digest) {
            $path = $this->locate($name);
            if (! $this->regular($path) || hash_file('sha256', $path) !== $digest || ! unlink($path)) {
                throw new RuntimeException('media-remove');
            }
        }

        return $this->verify($paths) + ['removed' => count($extras)];
    }
}
