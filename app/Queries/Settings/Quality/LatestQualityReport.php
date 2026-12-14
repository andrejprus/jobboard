<?php

namespace App\Queries\Settings\Quality;

use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use JsonException;
use League\Flysystem\UnableToReadFile;

/**
 * @phpstan-type ReportSummary array{
 *     checked_at: string,
 *     revision: string,
 *     environment: 'ci'|'local',
 *     worktree_dirty?: bool,
 *     gates: list<array{code: string, status: string}>
 * }
 */
final class LatestQualityReport
{
    private const PATH = 'platform-quality/latest.json';

    private const MAX_BYTES = 16384;

    private const DATE_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private const GATES = [
        'environment', 'architecture', 'static-analysis', 'php', 'frontend', 'database', 'seeders', 'taxonomy',
        'platform-quality', 'menus', 'pages',
        'forms', 'fields', 'design-system', 'api', 'security', 'localization', 'design', 'browser',
        'compatibility', 'accessibility', 'visual', 'visual-routes', 'seo', 'structured-data', 'performance',
        'documentation', 'git', 'validation', 'enums', 'translations', 'dependencies', 'platform-acceptance',
    ];

    private const STATUSES = ['passed', 'failed', 'blocked', 'skipped', 'not_applicable'];

    /** @return ReportSummary|null */
    public function read(): ?array
    {
        try {
            $stream = Storage::disk('local')->readStream(self::PATH);
        } catch (UnableToReadFile) {
            return null;
        }

        if (! is_resource($stream)) {
            return null;
        }

        try {
            $json = stream_get_contents($stream, self::MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }

        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return null;
        }

        try {
            $report = json_decode($json, true, depth: 8, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($report) || ($report['schema'] ?? null) !== 1) {
            return null;
        }

        $checkedAt = $report['checked_at'] ?? null;
        $revision = $report['revision'] ?? null;
        $environment = $report['environment'] ?? null;
        if (! is_string($checkedAt) || ! self::validTime($checkedAt)
            || ! is_string($revision) || preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $revision) !== 1
            || ($environment !== 'ci' && $environment !== 'local')
            || (array_key_exists('worktree_dirty', $report) && ! is_bool($report['worktree_dirty']))) {
            return null;
        }

        $gates = $report['gates'] ?? null;
        if (! is_array($gates) || ! array_is_list($gates) || $gates === [] || count($gates) > count(self::GATES)) {
            return null;
        }

        $verified = [];
        foreach ($gates as $gate) {
            if (! is_array($gate)) {
                return null;
            }

            $code = $gate['code'] ?? null;
            $status = $gate['status'] ?? null;
            if (! is_string($code) || ! in_array($code, self::GATES, true) || isset($verified[$code])
                || ! is_string($status) || ! in_array($status, self::STATUSES, true)) {
                return null;
            }

            $verified[$code] = ['code' => $code, 'status' => $status];
        }

        return [
            'checked_at' => $checkedAt,
            'revision' => $revision,
            'environment' => $environment,
            ...array_key_exists('worktree_dirty', $report) ? ['worktree_dirty' => $report['worktree_dirty']] : [],
            'gates' => array_values($verified),
        ];
    }

    private static function validTime(string $value): bool
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{3}Z\z/', $value) !== 1) {
            return false;
        }

        $time = DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value);

        return $time !== false && $time->format(self::DATE_FORMAT) === $value;
    }
}
