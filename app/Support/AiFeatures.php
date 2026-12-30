<?php

namespace App\Support;

final class AiFeatures
{
    public static function assistantEnabled(): bool
    {
        return config('ai.driver', 'null') !== 'null';
    }

    public static function ocrEnabled(): bool
    {
        $ocr = config('ai.ocr.driver');

        if (in_array($ocr, ['tesseract', 'ai'], true)) {
            return true;
        }

        if ($ocr === 'manual') {
            return false;
        }

        return self::assistantEnabled();
    }

    public static function voiceEnabled(): bool
    {
        return (bool) config('ai.voice.enabled') && self::assistantEnabled();
    }
}
