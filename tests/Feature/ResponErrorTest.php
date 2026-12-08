<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

test('401 berbentuk json dengan message', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonStructure(['message']);
});

test('403 berbentuk json dengan message', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/admin/dashboard')->assertForbidden()->assertJsonStructure(['message']);
});

test('404 model dan 404 rute memakai pesan seragam tanpa kebocoran', function () {
    $this->getJson('/api/v1/biota/tidak-ada')->assertNotFound()->assertExactJson(['message' => 'Data tidak ditemukan.']);
    $this->getJson('/api/v1/rute-tidak-ada')->assertNotFound()->assertExactJson(['message' => 'Data tidak ditemukan.']);
});

test('405 berbentuk json', function () {
    $this->postJson('/api/v1/biota')->assertStatus(405)->assertJsonStructure(['message']);
});

test('422 memuat message dan errors per kolom', function () {
    $this->postJson('/api/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors' => ['email', 'password']]);
});

test('429 berpesan indonesia dan memuat retry-after', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@x.id', 'password' => 'salah']);
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'x@x.id', 'password' => 'salah'])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Terlalu banyak permintaan. Coba lagi sebentar lagi.')
        ->assertHeader('Retry-After');
});

test('500 tidak membocorkan detail kesalahan', function () {
    config(['app.debug' => false]);
    Route::get('/api/v1/_uji-error', fn () => throw new RuntimeException('rahasia-internal'));

    $res = $this->getJson('/api/v1/_uji-error')->assertStatus(500);

    expect($res->getContent())->not->toContain('rahasia-internal')->not->toContain('RuntimeException');
});
