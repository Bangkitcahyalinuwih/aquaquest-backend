<?php

use App\Models\Biota;
use App\Models\KontenEdukasi;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** Membuat folder sumber seed sementara di luar repo. $berkas = ['edukasi/slug.jpg' => 'isi', ...] */
function sumberSeedSementara(array $berkas): string
{
    $folder = sys_get_temp_dir().'/aquaquest-seed-'.uniqid();

    foreach ($berkas as $path => $isi) {
        File::ensureDirectoryExists(dirname("{$folder}/{$path}"));
        File::put("{$folder}/{$path}", $isi);
    }

    return $folder;
}

test('gambar seed disalin dan rujukan edukasi yang filenya hilang diperbaiki', function () {
    Storage::fake('public');
    $sumber = sumberSeedSementara(['edukasi/uji-hotfix.jpg' => 'gambar-seed']);
    $konten = KontenEdukasi::factory()->create(['slug' => 'uji-hotfix', 'gambar' => 'edukasi/acak-hilang.jpg']);

    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])->assertSuccessful();

    expect($konten->fresh()->gambar)->toBe('edukasi/uji-hotfix.jpg');
    Storage::disk('public')->assertExists('edukasi/uji-hotfix.jpg');

    File::deleteDirectory($sumber);
});

test('rujukan yang filenya masih ada dan file yang sudah ada tidak diubah atau ditimpa', function () {
    Storage::fake('public');
    Storage::disk('public')->put('edukasi/unggahan-admin.jpg', 'asli');
    Storage::disk('public')->put('edukasi/uji-aman.jpg', 'versi-server');
    $sumber = sumberSeedSementara(['edukasi/uji-aman.jpg' => 'versi-repo']);
    $konten = KontenEdukasi::factory()->create(['slug' => 'uji-aman', 'gambar' => 'edukasi/unggahan-admin.jpg']);

    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])->assertSuccessful();

    expect($konten->fresh()->gambar)->toBe('edukasi/unggahan-admin.jpg');                  // rujukan valid tidak diganti
    expect(Storage::disk('public')->get('edukasi/uji-aman.jpg'))->toBe('versi-server');    // file yang ada tidak ditimpa

    File::deleteDirectory($sumber);
});

test('baris tanpa gambar diisi gambar seed bila tersedia', function () {
    Storage::fake('public');
    $sumber = sumberSeedSementara(['biota/uji-biota.jpg' => 'gambar-seed']);
    $biota = Biota::factory()->create(['slug' => 'uji-biota', 'gambar' => null]);

    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])->assertSuccessful();

    expect($biota->fresh()->gambar)->toBe('biota/uji-biota.jpg');

    File::deleteDirectory($sumber);
});

test('rujukan rusak tanpa gambar seed pengganti dibiarkan dan diberi peringatan', function () {
    Storage::fake('public');
    $sumber = sumberSeedSementara([]);
    $konten = KontenEdukasi::factory()->create(['slug' => 'tanpa-seed', 'gambar' => 'edukasi/hilang.jpg']);

    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])
        ->expectsOutputToContain('tanpa pengganti')
        ->assertSuccessful();

    expect($konten->fresh()->gambar)->toBe('edukasi/hilang.jpg');   // tidak dirusak

    File::deleteDirectory($sumber);
});

test('perintah aman dijalankan berulang', function () {
    Storage::fake('public');
    $sumber = sumberSeedSementara(['edukasi/uji-ulang.jpg' => 'gambar-seed']);
    $konten = KontenEdukasi::factory()->create(['slug' => 'uji-ulang', 'gambar' => 'edukasi/hilang.jpg']);

    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])->assertSuccessful();
    $this->artisan('aquaquest:salin-gambar-seed', ['--sumber' => $sumber])
        ->expectsOutputToContain('disalin: 0, rujukan diperbaiki: 0')
        ->assertSuccessful();

    expect($konten->fresh()->gambar)->toBe('edukasi/uji-ulang.jpg');

    File::deleteDirectory($sumber);
});
