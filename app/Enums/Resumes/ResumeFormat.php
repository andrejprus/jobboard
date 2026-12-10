<?php

namespace App\Enums\Resumes;

enum ResumeFormat: string
{
    case Pdf = 'pdf';
    case Docx = 'docx';
    case Html = 'html';
}
