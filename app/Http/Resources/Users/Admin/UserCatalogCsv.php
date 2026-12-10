<?php

namespace App\Http\Resources\Users\Admin;

use Closure;

final class UserCatalogCsv
{
    public function stream(iterable $users): Closure
    {
        $headings = [
            __('runtime.user_export.id'), __('runtime.user_export.name'), __('runtime.user_export.email'),
            __('runtime.user_export.role'), __('runtime.user_export.status'), __('runtime.user_export.registration'),
        ];

        return function () use ($users, $headings): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, array_map($this->spreadsheetSafe(...), $headings), escape: '');
            foreach ($users as $user) {
                fputcsv($stream, [
                    $user->id, $this->spreadsheetSafe($user->name), $this->spreadsheetSafe($user->email), $user->cabinet(),
                    $user->accountStatus()->value, $user->created_at?->toISOString(),
                ], escape: '');
            }
            fclose($stream);
        };
    }

    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
