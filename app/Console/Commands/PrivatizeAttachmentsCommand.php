<?php

namespace App\Console\Commands;

use App\Models\ChatAttachment;
use App\Models\TicketAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeAttachmentsCommand extends Command
{
    protected $signature = 'attachments:privatize';

    protected $description = 'Pindahkan berkas lampiran tiket dan chat dari disk publik ke disk privat';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('attachments');
        $moved = 0;
        $missing = 0;

        foreach ([TicketAttachment::class, ChatAttachment::class] as $model) {
            foreach ($model::query()->select('id', 'file_path')->lazyById() as $attachment) {
                $path = ltrim($attachment->file_path, '/');
                if ($path === '' || str_contains($path, '\\') || preg_match('~[\x00-\x1f\x7f]|(?:^|/)\.\.?(?:/|$)~', $path)) {
                    $this->error("Path lampiran tidak valid: {$attachment->getKey()}");

                    return self::FAILURE;
                }

                $source = $public->path($path);
                $target = $private->path($path);
                if (! is_file($source)) {
                    $missing += (int) ! is_file($target);

                    continue;
                }

                if (is_link($source) || file_exists($target) || is_link($target)) {
                    $this->error("Tidak dapat memindahkan lampiran tanpa menimpa berkas: {$path}");

                    return self::FAILURE;
                }

                $private->makeDirectory(dirname($path));
                if (! rename($source, $target)) {
                    $this->error("Gagal memindahkan lampiran: {$path}");

                    return self::FAILURE;
                }
                $moved++;
            }
        }

        $this->info("{$moved} lampiran dipindahkan.");
        if ($missing > 0) {
            $this->warn("{$missing} referensi lampiran tidak ditemukan di disk publik maupun privat.");
        }

        return self::SUCCESS;
    }
}
