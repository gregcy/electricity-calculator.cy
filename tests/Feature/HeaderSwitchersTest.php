<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('applies the saved or system theme before the page paints', function () {
    $html = $this->get('/en/')->assertSuccessful()->getContent();

    $script = strpos($html, "localStorage.getItem('theme')");
    $styles = strpos($html, '/build/assets/app');

    expect($script)->not->toBeFalse()
        ->and($html)->toContain("matchMedia('(prefers-color-scheme: dark)')")
        ->and($script)->toBeLessThan($styles);
});

it('shows the theme switcher with its three choices', function (string $url, array $labels) {
    $response = $this->get($url)->assertSuccessful();

    $response->assertSee('data-theme-switcher', false)
        ->assertSee('role="group" aria-label="'.$labels[0].'"', false)
        ->assertDontSee('role="radio"', false);

    foreach (['system', 'light', 'dark'] as $choice) {
        $response->assertSee('data-theme-choice="'.$choice.'"', false);
    }

    $response->assertSeeInOrder($labels);
})->with([
    'English' => ['/en/', ['Theme', 'Automatic theme (follows your device)', 'Light theme', 'Dark theme']],
    'Greek' => ['/el/', ['Θέμα', 'Αυτόματο θέμα (όπως η συσκευή σας)', 'Φωτεινό θέμα', 'Σκοτεινό θέμα']],
]);

it('shows the language switcher with the current language marked', function (string $url, string $current, string $other) {
    $this->get($url)->assertSuccessful()
        ->assertSee('<span aria-current="page" lang="'.$current.'"', false)
        ->assertSee('<a href="/'.$other.'/" hreflang="'.$other.'"', false)
        ->assertSeeInOrder(['English', 'Ελληνικά']);
})->with([
    'English' => ['/en/', 'en', 'el'],
    'Greek' => ['/el/', 'el', 'en'],
]);
