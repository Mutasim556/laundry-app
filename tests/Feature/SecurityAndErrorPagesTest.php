<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns 404 for protected internal paths and nonexistent pages without leaking sensitive content', function () {
    $paths = [
        '/.env',
        '/.env.local',
        '/.env.production',
        '/.htaccess',
        '/.htpasswd',
        '/config/database.php',
        '/config/app.php',
        '/vendor/autoload.php',
        '/routes/web.php',
        '/app/Models/User.php',
        '/.git/config',
        '/composer.json',
        '/composer.lock',
        '/backup.sql',
        '/nonexistent-page',
    ];

    foreach ($paths as $path) {
        $res = $this->get($path);
        $res->assertStatus(404);
        expect($res->getContent())
            ->not->toContain('APP_KEY=')
            ->not->toContain('DB_PASSWORD=')
            ->not->toContain('<?php');
    }

    $this->getJson('/nonexistent-page')
        ->assertStatus(404)
        ->assertJsonStructure(['message']);
});

it('renders all Fresh Go custom error views cleanly', function () {
    foreach (['400', '401', '403', '404', '405', '419', '422', '429', '500', '503'] as $code) {
        $html = view("errors.{$code}")->render();
        expect($html)
            ->toContain($code)
            ->toContain('Fresh Go Laundry');
    }
});

it('keeps legitimate public routes accessible', function () {
    $this->get('/')->assertOk();
    $this->get('/services')->assertOk();
});
