<?php

namespace App\Enums\Interviews;

enum InterviewType: string
{
    case Online = 'online';
    case Phone = 'phone';
    case Onsite = 'onsite';

    public function format(): InterviewFormat
    {
        return match ($this) {
            self::Online => InterviewFormat::Remote,
            self::Phone => InterviewFormat::Phone,
            self::Onsite => InterviewFormat::Onsite,
        };
    }

    public static function forFormat(InterviewFormat $format): self
    {
        return $format === InterviewFormat::Remote ? self::Online : self::from($format->value);
    }
}
