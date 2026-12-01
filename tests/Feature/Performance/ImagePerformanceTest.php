<?php

use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedFiles\Classes\ImagePerformance;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['dashed-files.images.performance_mode' => null]);
    ImagePerformance::forget();
});

it('staat standaard uit', function () {
    expect(ImagePerformance::enabled((string) Sites::getFirstSite()['id']))->toBeFalse();
});

it('volgt de instelling per site', function () {
    $siteId = (string) Sites::getFirstSite()['id'];

    ImagePerformance::set(true, $siteId);

    expect(ImagePerformance::stored($siteId))->toBeTrue()
        ->and(ImagePerformance::enabled($siteId))->toBeTrue();

    ImagePerformance::set(false, $siteId);

    expect(ImagePerformance::enabled($siteId))->toBeFalse();
});

it('laat de config boven de instelling gaan', function () {
    $siteId = (string) Sites::getFirstSite()['id'];
    ImagePerformance::set(true, $siteId);

    config(['dashed-files.images.performance_mode' => false]);

    expect(ImagePerformance::enabled($siteId))->toBeFalse();
});

it('leest 1 en 0 uit de env als aan en uit', function () {
    $siteId = (string) Sites::getFirstSite()['id'];

    config(['dashed-files.images.performance_mode' => '1']);
    expect(ImagePerformance::enabled($siteId))->toBeTrue();

    config(['dashed-files.images.performance_mode' => '0']);
    expect(ImagePerformance::enabled($siteId))->toBeFalse();
});

it('maakt een ladder onder de gevraagde breedte', function () {
    expect(ImagePerformance::autoWidths(1400))->toBe([400, 800, 1200, 1400])
        ->and(ImagePerformance::autoWidths(800))->toBe([400, 800])
        ->and(ImagePerformance::autoWidths(300))->toBe([])
        ->and(ImagePerformance::autoWidths(null))->toBe([]);
});

it('geeft de hoge voorrang maar een keer per verzoek', function () {
    expect(ImagePerformance::claimHighPriority())->toBeTrue()
        ->and(ImagePerformance::claimHighPriority())->toBeFalse();

    ImagePerformance::forget();

    expect(ImagePerformance::claimHighPriority())->toBeTrue();
});
