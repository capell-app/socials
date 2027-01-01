<?php

declare(strict_types=1);

use Capell\Core\Contracts\Extensions\ExtensionContribution;
use Capell\Core\Support\Manifest\ManifestValidator;
use Capell\Socials\Filament\Pages\SocialsPage;
use Capell\Socials\Manifest\SocialProfileModelContribution;
use Capell\Socials\Manifest\SocialsAdminPageContribution;
use Capell\Socials\Manifest\SocialSitePreferencesModelContribution;
use Capell\Socials\Manifest\SocialsWidgetContribution;
use Capell\Socials\Providers\AdminServiceProvider;

require_once dirname(__DIR__, 4) . '/tests/Support/ScreenshotRouteAssertions.php';

it('declares the shipped Socials package surfaces and Marketplace assets', function (): void {
    $packagePath = dirname(__DIR__, 2);
    $manifest = socialsJsonObject($packagePath . '/capell.json');
    $composer = socialsJsonObject($packagePath . '/composer.json');

    (new ManifestValidator)->validate($manifest, $composer, 'capell-app/socials', $packagePath . '/capell.json');

    $contributionDefinitions = $manifest['contributes'] ?? null;

    if (! is_array($contributionDefinitions)) {
        throw new RuntimeException('Socials manifest contributions must be an array.');
    }

    /** @var list<array<string, mixed>> $contributions */
    $contributions = [];

    foreach ($contributionDefinitions as $contribution) {
        if (! is_array($contribution)) {
            throw new RuntimeException('Socials manifest contributions must be objects.');
        }

        $contributions[] = $contribution;
    }

    $contributionClasses = [];

    foreach ($contributions as $contribution) {
        $class = $contribution['class'] ?? null;

        if (! is_string($class)) {
            throw new RuntimeException('Socials manifest contributions require a class.');
        }

        $contributionClasses[] = $class;

        expect(class_exists($class))->toBeTrue()
            ->and(is_subclass_of($class, ExtensionContribution::class))->toBeTrue();
    }

    $providers = $manifest['providers'] ?? null;
    $traceability = $manifest['contributionTraceability'] ?? null;

    if (! is_array($providers) || ! is_array($traceability)) {
        throw new RuntimeException('Socials manifest provider and traceability metadata must be objects.');
    }

    $adminPageContribution = collect($contributions)
        ->first(static fn (array $contribution): bool => ($contribution['class'] ?? null) === SocialsAdminPageContribution::class);
    $security = $manifest['security'] ?? null;
    $adminSurface = is_array($security) ? $security['adminSurface'] ?? null : null;

    if (! is_array($adminPageContribution) || ! is_array($adminSurface)) {
        throw new RuntimeException('Socials admin authorization metadata must be objects.');
    }

    expect($manifest['product'])->toMatchArray(['tier' => 'free', 'bundle' => 'foundation'])
        ->and($manifest['permissions'])->toBe([SocialsPage::VIEW_PERMISSION])
        ->and($adminPageContribution['permission'] ?? null)->toBe(SocialsPage::VIEW_PERMISSION)
        ->and($adminSurface['permissions'] ?? null)->toBe([SocialsPage::VIEW_PERMISSION])
        ->and($providers['admin'])->toContain(AdminServiceProvider::class)
        ->and($traceability['deferredContributions'])->toBe([])
        ->and($contributionClasses)->toContain(
            SocialProfileModelContribution::class,
            SocialSitePreferencesModelContribution::class,
            SocialsAdminPageContribution::class,
            SocialsWidgetContribution::class,
        );

    $marketplace = $manifest['marketplace'] ?? null;
    $screenshots = is_array($marketplace) ? $marketplace['screenshots'] ?? null : null;

    if (! is_array($screenshots)) {
        throw new RuntimeException('Socials Marketplace screenshots must be an array.');
    }

    foreach ($screenshots as $screenshot) {
        if (! is_array($screenshot) || ! is_string($screenshot['path'] ?? null)) {
            throw new RuntimeException('Socials Marketplace screenshot metadata is invalid.');
        }

        expect($screenshot['alt'] ?? null)->toBeString()->not->toBe('')
            ->and($screenshot['caption'] ?? null)->toBeString()->not->toBe('')
            ->and(is_file($packagePath . '/' . $screenshot['path']))->toBeTrue();
    }

    $screenshotContract = socialsJsonObject($packagePath . '/docs/screenshots.json');
    $contractEntries = $screenshotContract['entries'] ?? null;

    if (! is_array($contractEntries)) {
        throw new RuntimeException('Socials screenshot contract entries must be an array.');
    }

    $requiredEntries = collect($contractEntries)
        ->filter(static fn (mixed $entry): bool => is_array($entry) && ($entry['required'] ?? false) === true);
    $galleryPaths = $requiredEntries
        // Match gallery-quality.cjs: illustrative captures are documentation only.
        ->reject(static fn (array $entry): bool => is_string($entry['fixtureKind'] ?? null) && str_starts_with($entry['fixtureKind'], 'illustrative-'))
        ->map(static fn (array $entry): string => str_replace('packages/socials/', '', (string) ($entry['screenshotPath'] ?? '')))
        ->values()
        ->all();
    $requiredScreenshotPaths = $requiredEntries
        ->map(static fn (array $entry): string => str_replace('packages/socials/', '', (string) ($entry['screenshotPath'] ?? '')))
        ->values()
        ->all();

    expect($requiredScreenshotPaths)->toBe([
        'docs/screenshots/socials-site-profile-management.png',
        'docs/screenshots/socials-defaults-and-preview.png',
        'docs/screenshots/socials-follow-widget.png',
        'docs/screenshots/socials-share-widget.png',
        'docs/screenshots/socials-registry-extension.png',
        'docs/screenshots/socials-close-up.webp',
    ])->and(array_column($screenshots, 'path'))->toBe([
        'docs/screenshots/socials-close-up.webp',
        'docs/assets/marketplace/extension-card.svg',
        ...array_diff($galleryPaths, ['docs/screenshots/socials-close-up.webp']),
    ]);

    $previewEntry = collect($contractEntries)
        ->first(static fn (mixed $entry): bool => is_array($entry) && ($entry['id'] ?? null) === 'socials-defaults-and-preview');

    expect($previewEntry)->toMatchArray([
        'interactions' => [
            ['type' => 'scrollIntoView', 'selector' => '[data-capell-socials-admin-preview] a[href*="linkedin.com/sharing/"]'],
        ],
    ]);

    $unsavedPreviewEntry = collect($contractEntries)
        ->first(static fn (mixed $entry): bool => is_array($entry) && ($entry['id'] ?? null) === 'socials-unsaved-preview');
    $saveErrorEntry = collect($contractEntries)
        ->first(static fn (mixed $entry): bool => is_array($entry) && ($entry['id'] ?? null) === 'socials-save-error');

    expect($unsavedPreviewEntry)->toMatchArray([
        'colorSchemes' => ['light', 'dark'],
        'required' => false,
        'interactions' => [
            ['type' => 'click', 'selector' => '.fi-fo-repeater-item:first-child .fi-fo-repeater-item-header'],
            ['type' => 'click', 'selector' => '.fi-fo-repeater-item:first-child [data-capell-socials-profile-label-toggle]'],
            ['type' => 'fill', 'selector' => '.fi-fo-repeater-item:first-child [data-capell-socials-profile-custom-label]', 'value' => 'Follow this site'],
            ['type' => 'waitFor', 'selector' => '[data-capell-socials-admin-preview] a[aria-label="Follow this site"]'],
            ['type' => 'waitFor', 'selector' => '[data-capell-socials-save-status="dirty"]'],
            ['type' => 'scrollIntoView', 'selector' => '[data-capell-socials-admin-preview] a[aria-label="Follow this site"]'],
        ],
    ])->and($saveErrorEntry)->toMatchArray([
        'colorSchemes' => ['light', 'dark'],
        'required' => false,
        'interactions' => [
            ['type' => 'click', 'selector' => '.fi-fo-repeater-item:first-child .fi-fo-repeater-item-header'],
            ['type' => 'fill', 'selector' => '.fi-fo-repeater-item:first-child [data-capell-socials-profile-value]', 'value' => 'https://facebook.com/capell'],
            ['type' => 'click', 'selector' => '[data-capell-socials-save]'],
            ['type' => 'waitFor', 'selector' => '[data-capell-socials-save-status="error"]'],
        ],
    ]);

    foreach ($requiredScreenshotPaths as $path) {
        expect(is_file($packagePath . '/' . $path))->toBeTrue();
    }

    expect(is_file($packagePath . '/.github/workflows/forward-pr-to-monorepo.yml'))->toBeTrue();
    // A fresh router prevents preloaded fixture URLs from hiding a removed route.
    foreach (['follow', 'share', 'registry'] as $surface) {
        assertScreenshotFixtureRouteMatches(
            '/screenshot-fixtures/socials/' . $surface,
            dirname($packagePath, 2) . '/workbench/routes/screenshot-fixtures.php',
        );
    }

});

/** @return array<string, mixed> */
function socialsJsonObject(string $path): array
{
    $contents = file_get_contents($path);

    if (! is_string($contents)) {
        throw new RuntimeException(sprintf('Unable to read [%s].', $path));
    }

    $decoded = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

    if (! is_array($decoded)) {
        throw new RuntimeException(sprintf('[%s] must contain a JSON object.', $path));
    }

    $object = [];

    foreach ($decoded as $key => $value) {
        if (! is_string($key)) {
            throw new RuntimeException(sprintf('[%s] must contain a JSON object.', $path));
        }

        $object[$key] = $value;
    }

    return $object;
}
