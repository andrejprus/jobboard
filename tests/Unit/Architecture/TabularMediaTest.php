<?php

namespace Tests\Unit\Architecture;

use App\Rules\Messaging\TabularAttachment;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

final class TabularMediaTest extends TestCase
{
    public function test_it_reads_a_real_workbook_and_rejects_text_pretending_to_be_one(): void
    {
        self::assertTrue(DemoMediaFiles::upload(DemoMediaFiles::xlsx(), 'rubric.xlsx',
            fn (UploadedFile $file) => TabularAttachment::workbook($file->path())));
        self::assertFalse(DemoMediaFiles::upload('plain text', 'wrong.xlsx',
            fn (UploadedFile $file) => TabularAttachment::workbook($file->path())));
    }

    public function test_it_allows_plain_text_and_csv_data_with_no_formulas(): void
    {
        self::assertTrue(DemoMediaFiles::upload("Criterion,Weight\nClarity,2\n", 'rubric.csv',
            fn (UploadedFile $file) => TabularAttachment::text($file->path(), csv: true)));
        self::assertFalse(DemoMediaFiles::upload("Criterion,Weight\nClarity,=1+1\n", 'formula.csv',
            fn (UploadedFile $file) => TabularAttachment::text($file->path(), csv: true)));
        self::assertTrue(DemoMediaFiles::upload("Interview notes\nDemonstration sample", 'readme.txt',
            fn (UploadedFile $file) => TabularAttachment::text($file->path(), csv: false)));
        self::assertFalse(DemoMediaFiles::upload("bad\x00data", 'binary.txt',
            fn (UploadedFile $file) => TabularAttachment::text($file->path(), csv: false)));
    }
}
