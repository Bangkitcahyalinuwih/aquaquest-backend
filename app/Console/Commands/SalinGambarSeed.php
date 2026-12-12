<?php

namespace App\Console\Commands;

use App\Models\Biota;
use App\Models\KontenEdukasi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class SalinGambarSeed extends Command
{
    protected $signature = 'aquaquest:salin-gambar-seed {--sumber= : Folder sumber gambar seed (bawaan: database/seeders/images)}';

    protected $description = 'Salin gambar seed ke disk gambar dan perbaiki rujukan gambar yang filenya hilang (aman diulang)';

    public function handle(): int
    {
        $sumber = $this->option('sumber') ?: database_path('seeders/images');
        $disk = Storage::disk(config('aquaquest.gambar_disk'));
        $disalin = 0;
        $diperbaiki = 0;
        $tanpaPengganti = 0;

        // 1. Salin gambar seed yang belum ada di disk (tidak pernah menimpa file yang sudah ada)
        if (File::isDirectory($sumber)) {
            foreach (File::allFiles($sumber) as $berkas) {
                $tujuan = str_replace('\\', '/', $berkas->getRelativePathname());   // contoh: edukasi/slug.jpg

                if (! $disk->exists($tujuan)) {
                    $disk->put($tujuan, File::get($berkas->getPathname()));
                    $disalin++;
                }
            }
        }

        // 2. Baris yang tidak punya gambar, atau filenya hilang, diarahkan ke gambar seed bernama slug (bila ada)
        foreach ([Biota::class => 'biota', KontenEdukasi::class => 'edukasi'] as $model => $folder) {
            $model::query()->each(function ($data) use ($disk, $folder, &$diperbaiki, &$tanpaPengganti) {
                if ($data->gambar && $disk->exists($data->gambar)) {
                    return;   // file masih ada: jangan diubah
                }

                foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                    $kandidat = "{$folder}/{$data->slug}.{$ext}";

                    if ($disk->exists($kandidat)) {
                        $data->update(['gambar' => $kandidat]);
                        $diperbaiki++;

                        return;
                    }
                }

                if ($data->gambar) {
                    $tanpaPengganti++;   // rujukan rusak dan tidak ada gambar seed pengganti
                }
            });
        }

        $this->info("Gambar seed disalin: {$disalin}, rujukan diperbaiki: {$diperbaiki}");

        if ($tanpaPengganti > 0) {
            $this->warn("Rujukan rusak tanpa pengganti: {$tanpaPengganti}. Unggah ulang gambarnya lewat panel admin.");
        }

        return self::SUCCESS;
    }
}
