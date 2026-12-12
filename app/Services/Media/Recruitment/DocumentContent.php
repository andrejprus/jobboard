<?php

namespace App\Services\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;

final readonly class DocumentContent
{
    public const string PDF = 'application/pdf';

    public const string XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const string JSON = 'application/json';

    public const string CSV = 'text/csv';

    public const array EXTENSIONS = [self::PDF => 'pdf', self::XLSX => 'xlsx', self::JSON => 'json', self::CSV => 'csv'];

    public const int KILOBYTES = 5120;

    public function __construct(
        public DocumentPurpose $purpose,
        public string $name,
        public string $bytes,
        public string $mime = self::PDF,
        public ?string $sampleKey = null,
    ) {}
}
