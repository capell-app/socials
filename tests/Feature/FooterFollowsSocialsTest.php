<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Extenders\SiteSchemaExtender;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Models\Theme;
use Capell\Socials\Actions\ImportLegacySocialProfilesAction;
use Capell\Socials\Filament\Extenders\SocialsSiteSchemaExtender;
use Capell\Socials\Models\SocialProfile;
use Capell\Socials\Providers\SocialsServiceProvider;
use Capell\Tests\Support\RenderedDocument;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\get;

use Symfony\Component\HttpFoundation\Response;

/** @param list<array<string, string>> $links */
function siteWithFooterLinks(array $links): Site
{
    $language = Language::factory()->english()->create();
    $site = Site::factory()->theme(Theme::factory()->default()->create())
        ->create(['name' => 'Pottery', 'language_id' => $language->id, 'meta' => ['social_links' => $links]]);
    $site->translations()->create(['language_id' => $language->id, 'title' => 'Pottery']);
    SiteDomain::factory()->site($site)->language($language)->create([
        'domain' => 'pottery.example', 'scheme' => 'http', 'path' => null, 'default' => true, 'status' => true,
    ]);
    $page = Page::factory()->site($site)->published()->withTranslations($language, ['title' => 'About'])->create();
    $address = PageUrl::query()->where('pageable_id', $page->id)->where('language_id', $language->id)->first()
        ?? PageUrl::factory()->site($site)->language($language)->page($page)->make();
    $address->forceFill(['url' => '/about', 'status' => true, 'type' => null])->save();

    return $site;
}

/**
 * @param  TestResponse<Response>  $response
 * @return array<string, string> the words of each link by its address
 */
function footerSocialLinks(TestResponse $response): array
{
    $links = [];

    foreach (new RenderedDocument((string) $response->assertOk()->getContent())->elements('//*[contains(@class, "footer-social-links")]//a') as $link) {
        $links[$link->getAttribute('href')] = trim((string) $link->textContent);
    }

    return $links;
}

beforeEach(function (): void {
    Blueprint::factory()->page()->default()->create();
    Layout::query()->where('key', 'default')->exists() || Layout::factory()->default()->create();
});

it('leaves the social links in the footer as they were while Socials is downloaded, added and turned off', function (): void {
    siteWithFooterLinks([
        ['type' => 'instagram', 'url' => 'https://www.instagram.com/pottery', 'icon' => 'fab-instagram'],
        ['type' => 'facebook', 'url' => 'https://www.facebook.com/pottery', 'title' => 'Like our pottery'],
        ['type' => 'Etsy', 'url' => 'https://www.etsy.com/shop/pottery'],
    ]);

    CapellCore::forcePackageInstalled(SocialsServiceProvider::$packageName, false);
    $before = footerSocialLinks(get('http://pottery.example/about'));

    expect(array_keys($before))->toBe([
        'https://www.instagram.com/pottery', 'https://www.facebook.com/pottery', 'https://www.etsy.com/shop/pottery',
    ]);

    CapellCore::forcePackageInstalled(SocialsServiceProvider::$packageName);
    ImportLegacySocialProfilesAction::run();
    $added = footerSocialLinks(get('http://pottery.example/about'));

    CapellCore::forcePackageInstalled(SocialsServiceProvider::$packageName, false);
    $off = footerSocialLinks(get('http://pottery.example/about'));

    expect($added)->toBe($before)->and($off)->toBe($before);
});

it('shows in the footer what the owner shows and hides in Socials', function (): void {
    $site = siteWithFooterLinks([
        ['type' => 'instagram', 'url' => 'https://www.instagram.com/pottery', 'icon' => 'fab-instagram'],
        ['type' => 'facebook', 'url' => 'https://www.facebook.com/pottery', 'icon' => 'fab-facebook-f'],
    ]);
    ImportLegacySocialProfilesAction::run();

    SocialProfile::query()->where('network_key', 'instagram')->sole()->update(['is_enabled' => false]);
    SocialProfile::query()->create([
        'site_id' => $site->id, 'network_key' => 'youtube', 'profile_value' => 'https://www.youtube.com/@pottery', 'sort_order' => 9, 'is_enabled' => true,
    ]);

    expect(array_keys(footerSocialLinks(get('http://pottery.example/about'))))
        ->toBe(['https://www.facebook.com/pottery', 'https://youtube.com/@pottery']);

    SocialProfile::query()->get()->each->update(['is_enabled' => false]);
    expect(footerSocialLinks(get('http://pottery.example/about')))->toBe([]);
});

it('says on the site form where the social links are now', function (): void {
    $extenders = collect(app()->tagged(SiteSchemaExtender::TAG))->filter(fn (mixed $extender): bool => $extender instanceof SocialsSiteSchemaExtender);

    expect($extenders)->toHaveCount(1)
        ->and(__('capell-socials::socials.site_form.moved'))->toBe('Social links are kept on the Socials screen. What you show there is what visitors see.');
});
