<?php

namespace App\Enums\Reports;

enum ExportFormat: string
{
    case Json = 'json';
    case Csv = 'csv';
    case Xlsx = 'xlsx';
    case Pdf = 'pdf';
}
