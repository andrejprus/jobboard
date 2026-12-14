<?php

declare(strict_types=1);

// Tokenize without loading application classes or evaluating configuration and fixture code.
$paths = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
foreach ($paths as $file) {
    $source = file_get_contents($file);
    if ($source === false) {
        throw new RuntimeException("Cannot read $file");
    }
    $code = '';
    foreach (token_get_all($source) as $token) {
        $code .= is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
            ? ' '.str_repeat("\n", substr_count($token[1], "\n")) : $token[1]);
    }
    echo json_encode([$file, $code], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";
}
