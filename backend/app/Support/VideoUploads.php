<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Regras de validação dos uploads de vídeo, que dependem de
 * `media.video_transcode`. Com ffmpeg (Fly) aceita MP4/MOV/WEBM até 100 MB,
 * porque o ProcessUploadedVideoJob recomprime tudo. Sem ffmpeg (Hostinger)
 * o ficheiro é publicado tal como vem, por isso só MP4 até 20 MB.
 */
final class VideoUploads
{
    public const MAX_KB = 20480;

    public const MESSAGE = 'Envia um vídeo MP4 até 20 MB.';

    public static function transcodes(): bool
    {
        return (bool) config('media.video_transcode');
    }

    /** Campo só de vídeo (vídeo da página Luku). */
    public static function videoRules(): array
    {
        return self::transcodes()
            ? ['mimes:mp4,mov,webm', 'max:102400']
            : ['mimetypes:video/mp4', 'max:'.self::MAX_KB];
    }

    /**
     * Campo que aceita imagem ou vídeo (stories, promoções, página Sobre).
     * As imagens seguem as regras de sempre. Sem ffmpeg, um vídeo que não
     * seja MP4 ou passe dos 20 MB falha com MESSAGE (MOV e WEBM passam o
     * `mimes` de propósito, para a mensagem dizer o que fazer).
     */
    public static function imageOrVideoRules(): array
    {
        $rules = ['mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:102400'];

        if (! self::transcodes()) {
            $rules[] = function (string $attribute, mixed $value, Closure $fail): void {
                if (! $value instanceof UploadedFile) {
                    return;
                }
                $mime = (string) $value->getMimeType();
                if (str_starts_with($mime, 'video/')
                    && ($mime !== 'video/mp4' || $value->getSize() > self::MAX_KB * 1024)) {
                    $fail(self::MESSAGE);
                }
            };
        }

        return $rules;
    }

    /** Mensagens em português das regras de `videoRules()` para `$attribute`. */
    public static function messages(string $attribute): array
    {
        return self::transcodes() ? [] : [
            "{$attribute}.mimetypes" => self::MESSAGE,
            "{$attribute}.max" => self::MESSAGE,
        ];
    }
}
