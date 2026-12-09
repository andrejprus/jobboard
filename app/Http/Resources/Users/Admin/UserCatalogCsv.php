<?php

namespace App\Http\Resources\Users\Admin;

final class UserCatalogCsv
{
    public function stream(iterable $users): void
    {
        $stream = fopen('php://output', 'w');
        fputcsv($stream, ['ID', 'Name', 'Email', 'Role', 'Status', 'Registration'], escape: '');
        foreach ($users as $user) {
            fputcsv($stream, [
                $user->id, $this->spreadsheetSafe($user->name), $this->spreadsheetSafe($user->email), $user->cabinet(),
                $user->isBlocked() ? 'blocked' : 'active', $user->created_at?->toISOString(),
            ], escape: '');
        }
        fclose($stream);
    }

    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
