<?php

namespace App\Support\Candidates;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ResumeDocument
{
    public static function persist(array $input): array
    {
        if (isset($input['file'])) {
            $file = $input['file'];
            $path = $file->store('resumes', 'local');
            abort_unless($path, 500, 'The resume could not be stored.');

            return [
                'path' => $path,
                'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                'format' => pathinfo($path, PATHINFO_EXTENSION),
                'size_bytes' => $file->getSize(),
            ];
        }

        $content = $input['content'];
        $template = $input['template'];
        $html = self::render($content, $template);
        $path = 'resumes/'.Str::uuid().'.html';
        abort_unless(Storage::disk('local')->put($path, $html), 500, 'The resume could not be stored.');

        return [
            'path' => $path,
            'original_name' => 'resume.html',
            'format' => 'html',
            'size_bytes' => strlen($html),
            'content' => $content,
            'template' => $template,
        ];
    }

    private static function render(array $content, string $template): string
    {
        $name = e($content['name']);
        $headline = e($content['headline'] ?? '');
        $sections = '';

        foreach ([
            'contacts' => 'Contact',
            'summary' => 'Profile',
            'experience' => 'Experience',
            'education' => 'Education',
            'skills' => 'Skills',
        ] as $key => $label) {
            if (filled($content[$key] ?? null)) {
                $sections .= "<section><h2>{$label}</h2><p>".e($content[$key]).'</p></section>';
            }
        }

        $accent = $template === 'modern' ? '#164e63' : '#1f2937';
        $font = $template === 'modern' ? 'system-ui, sans-serif' : 'Georgia, serif';

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$name} — Resume</title>
<style>
@page { margin: 18mm; }
body { margin: 3rem auto; padding: 0 1rem; max-width: 760px; font: 16px/1.5 {$font}; color: #17212b; }
header { border-bottom: 2px solid {$accent}; padding-bottom: 0.6rem; }
h1, h2 { color: {$accent}; margin-bottom: 0; overflow-wrap: anywhere; }
h2 { font-size: 1.15rem; }
p { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0.4rem 0 1rem; }
h2 { break-after: avoid; }
@media print { body { margin: 0; padding: 0; max-width: none; font-size: 11pt; } }
</style>
</head>
<body><main><header><h1>{$name}</h1><p>{$headline}</p></header>{$sections}</main></body>
</html>
HTML;
    }
}
